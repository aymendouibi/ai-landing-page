<?php

namespace Tests\Feature;

use App\Models\AiModelConfig;
use App\Services\AI\FreeModelCatalog;
use App\Services\AI\ModelSelector;
use App\Services\AI\OpenRouterClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FreeModelSelectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config([
            'services.openrouter.base_url' => 'https://router.test/v1',
            'services.openrouter.api_key' => 'test-key',
            'services.openrouter.edit_model' => null,
            'services.openrouter.fallback_models' => null,
        ]);
    }

    private function model(string $id, ?int $score, array $overrides = []): array
    {
        return array_replace([
            'id' => $id,
            'pricing' => ['prompt' => '0', 'completion' => '0'],
            'context_length' => 128000,
            'architecture' => ['output_modalities' => ['text']],
            'top_provider' => ['max_completion_tokens' => 32000],
            'supported_parameters' => ['response_format'],
            'benchmarks' => $score === null ? null : ['artificial_analysis' => ['intelligence_index' => $score]],
        ], $overrides);
    }

    private function fakeRouter(callable $chat): void
    {
        Http::fake([
            'router.test/v1/models' => Http::response(['data' => [
                $this->model('a/weak:free', 4),
                $this->model('a/strong:free', 14),
                $this->model('a/paid', 60, ['pricing' => ['prompt' => '0.001', 'completion' => '0.002']]),
                $this->model('a/music:free', 50, ['architecture' => ['output_modalities' => ['text', 'audio']]]),
                $this->model('stealth/logger', 50),
            ]]),
            'router.test/v1/chat/completions' => $chat,
        ]);
    }

    public function test_picks_the_strongest_free_chat_model(): void
    {
        $this->fakeRouter(fn () => Http::response([]));

        $this->assertSame(['a/strong:free', 'a/weak:free'], app(FreeModelCatalog::class)->ids());
        $this->assertSame('a/strong:free', app(ModelSelector::class)->getModelForTask('editing'));
    }

    public function test_a_paid_setting_left_in_the_database_is_ignored(): void
    {
        $this->fakeRouter(fn () => Http::response([]));
        AiModelConfig::create(['task' => 'editing', 'provider' => 'openrouter', 'model' => 'a/paid', 'is_active' => true]);

        $this->assertSame('a/strong:free', app(ModelSelector::class)->getModelForTask('editing'));
    }

    public function test_moves_to_the_next_free_model_when_one_fails(): void
    {
        $this->fakeRouter(fn ($request) => $request['model'] === 'a/strong:free'
            ? Http::response(['error' => 'No longer free'], 404)
            : Http::response(['choices' => [['message' => ['content' => '{"ok":true}']]], 'model' => $request['model']]));

        $result = app(OpenRouterClient::class)->chatCompletion([['role' => 'user', 'content' => 'hi']], 'a/paid', [], true);

        $this->assertSame('a/weak:free', $result['model_used']);
        // The failed model is tried last next time.
        $this->assertSame('a/weak:free', app(FreeModelCatalog::class)->best());
        Http::assertNotSent(fn ($request) => ($request['model'] ?? null) === 'a/paid');
    }

    public function test_a_well_formed_but_useless_reply_moves_to_the_next_model(): void
    {
        $this->fakeRouter(fn ($request) => Http::response(['model' => $request['model'], 'choices' => [['message' => [
            'content' => $request['model'] === 'a/strong:free' ? '{"": {}}' : '{"operations":[]}',
        ]]]]));

        $result = app(OpenRouterClient::class)->chatCompletion([['role' => 'user', 'content' => 'hi']], null, [], true);

        $this->assertSame('a/weak:free', $result['model_used']);
    }

    public function test_the_caller_can_reject_a_reply(): void
    {
        $this->fakeRouter(fn ($request) => Http::response(['model' => $request['model'], 'choices' => [['message' => [
            'content' => json_encode(['from' => $request['model']]),
        ]]]]));

        $result = app(OpenRouterClient::class)->chatCompletion(
            [['role' => 'user', 'content' => 'hi']], null, [], true,
            fn (string $content) => str_contains($content, 'weak')
        );

        $this->assertSame('a/weak:free', $result['model_used']);
    }

    public function test_stops_at_once_when_the_key_is_rejected(): void
    {
        $this->fakeRouter(fn () => Http::response(['error' => 'User not found'], 401));

        try {
            app(OpenRouterClient::class)->chatCompletion([['role' => 'user', 'content' => 'hi']]);
            $this->fail('Expected an exception');
        } catch (\Exception $e) {
            $this->assertStringContainsString('401', $e->getMessage());
        }

        Http::assertSentCount(2); // model list + one attempt
    }

    public function test_a_withdrawn_free_model_pinned_in_settings_is_skipped(): void
    {
        $this->fakeRouter(fn ($request) => Http::response(['choices' => [['message' => ['content' => '{"ok":true}']]], 'model' => $request['model']]));
        AiModelConfig::create(['task' => 'editing', 'provider' => 'openrouter', 'model' => 'gone/old:free', 'is_active' => true]);
        config(['services.openrouter.fallback_models' => 'gone/other:free']);

        $this->assertSame('a/strong:free', app(ModelSelector::class)->getModelForTask('editing'));

        $result = app(OpenRouterClient::class)->chatCompletion([['role' => 'user', 'content' => 'hi']], 'gone/old:free');
        $this->assertSame('a/strong:free', $result['model_used']);
        Http::assertNotSent(fn ($request) => str_starts_with((string) ($request['model'] ?? ''), 'gone/'));
    }

    public function test_a_model_withdrawn_mid_cache_reloads_the_list(): void
    {
        $listCalls = 0;
        Http::fake([
            'router.test/v1/models' => function () use (&$listCalls) {
                $listCalls++;
                // Second time round OpenRouter no longer lists the strong model.
                return Http::response(['data' => $listCalls === 1
                    ? [$this->model('a/strong:free', 14), $this->model('a/weak:free', 4)]
                    : [$this->model('a/weak:free', 4), $this->model('a/new:free', 10)]]);
            },
            'router.test/v1/chat/completions' => fn ($request) => $request['model'] === 'a/strong:free'
                ? Http::response(['error' => ['message' => 'No endpoints found for a/strong:free.']], 404)
                : Http::response(['choices' => [['message' => ['content' => 'ok']]], 'model' => $request['model']]),
        ]);

        $result = app(OpenRouterClient::class)->chatCompletion([['role' => 'user', 'content' => 'hi']]);
        $this->assertSame('a/weak:free', $result['model_used']);

        // The next request reads the fresh list instead of the cached one.
        $this->assertSame(['a/new:free', 'a/weak:free'], app(FreeModelCatalog::class)->ids());
        $this->assertSame(2, $listCalls);
    }
}
