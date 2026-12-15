<?php

namespace App\Services\AI;

use App\Services\AI\Prompts\PromptHelper;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OpenRouterClient
{
    protected string $apiKey;
    protected string $baseUrl;

    /** Free models tried per request, before the catch-all free router. */
    protected const MAX_ATTEMPTS = 4;

    /** Total time spent across attempts; the app gives up soon after this. */
    protected const BUDGET_SECONDS = 55;

    protected FreeModelCatalog $catalog;

    public function __construct(?FreeModelCatalog $catalog = null)
    {
        $this->catalog = $catalog ?? new FreeModelCatalog();
        $this->apiKey = (string) config('services.openrouter.api_key');
        $this->baseUrl = (string) config('services.openrouter.base_url', 'https://openrouter.ai/api/v1');
    }

    /**
     * Send a chat completion request to OpenRouter with automatic model fallback cascade.
     *
     * @param array<array{role: string, content: string}> $messages
     * @param string|null $preferredModel
     * @param array<string, mixed> $parameters
     * @param bool $jsonMode
     * @param (callable(string): bool)|null $accept  false moves on to the next model
     * @return array{content: string, model_used: string, tokens_input: int, tokens_output: int, cost: float}
     * @throws Exception
     */
    public function chatCompletion(
        array $messages,
        ?string $preferredModel = null,
        array $parameters = [],
        bool $jsonMode = false,
        ?callable $accept = null
    ): array {
        if (empty($this->apiKey)) {
            throw new Exception('OpenRouter API key is not configured.');
        }

        $configured = config('services.openrouter.fallback_models');
        $configured = is_array($configured)
            ? $configured
            : array_filter(array_map('trim', explode(',', (string) $configured)));

        $modelsToTry = collect([$preferredModel])
            ->concat($this->catalog->ids())
            ->concat($configured)
            ->filter(fn ($model) => $model && $this->catalog->isFree($model))
            ->reject(fn ($model) => $model === FreeModelCatalog::ANY_FREE)
            ->unique()
            ->take(self::MAX_ATTEMPTS)
            ->push(FreeModelCatalog::ANY_FREE)
            ->values();

        $lastException = null;
        $deadline = microtime(true) + self::BUDGET_SECONDS;

        foreach ($modelsToTry as $model) {
            $remaining = (int) floor($deadline - microtime(true));
            if ($remaining < 5) {
                break;
            }

            try {
                $result = $this->executeRequest($model, $messages, $parameters, $jsonMode, min(30, $remaining));

                // A reply can be well-formed and still useless, e.g. {"": {}}.
                if (($jsonMode && $this->isBlankJson($result['content'])) || ($accept && !$accept($result['content']))) {
                    throw new Exception("Unusable OpenRouter response from model {$model}");
                }

                return $result;
            } catch (Exception $e) {
                Log::warning("OpenRouter model {$model} failed: {$e->getMessage()}. Attempting fallback...");
                $this->catalog->markFailed($model);
                $lastException = $e;

                // The model was withdrawn: reload the list so the next request
                // only sees models OpenRouter offers now.
                if ($this->isWithdrawn($e)) {
                    $this->catalog->refresh();
                }

                // A rejected key fails the same way on every model.
                if ($e->getCode() === 401) {
                    break;
                }
            }
        }

        throw new Exception("All OpenRouter models failed. Last error: " . ($lastException?->getMessage() ?? 'Unknown error'));
    }

    protected function isWithdrawn(Exception $e): bool
    {
        return $e->getCode() === 404
            || ($e->getCode() === 400 && preg_match('/not a valid model|no endpoints found|model.*(not found|does not exist|deprecated)/i', $e->getMessage()));
    }

    protected function isBlankJson(string $content): bool
    {
        try {
            $data = PromptHelper::extractJson($content);
        } catch (Exception) {
            return false; // Left to the caller, which may recover.
        }
        unset($data['']);

        return $data === [];
    }

    /**
     * Execute HTTP request to OpenRouter.
     *
     * @param string $model
     * @param array<array{role: string, content: string}> $messages
     * @param array<string, mixed> $parameters
     * @param bool $jsonMode
     * @return array{content: string, model_used: string, tokens_input: int, tokens_output: int, cost: float}
     * @throws Exception
     */
    protected function executeRequest(
        string $model,
        array $messages,
        array $parameters,
        bool $jsonMode,
        int $timeout = 30
    ): array {
        $info = $this->catalog->find($model);

        $body = array_merge([
            'model' => $model,
            'messages' => $messages,
            'temperature' => 0.7,
            'max_tokens' => 6000,
        ], $parameters);

        if ($info['max_output']) {
            $body['max_tokens'] = min($body['max_tokens'], $info['max_output']);
        }

        // Thinking is slow and eats the output budget; skip it where allowed.
        if ($info['reasoning'] === 'optional') {
            $body['reasoning'] = ['enabled' => false];
        }

        // Some free models reject response_format; the prompts ask for JSON anyway.
        if ($jsonMode && ($info['json'] || $model === FreeModelCatalog::ANY_FREE)) {
            $body['response_format'] = ['type' => 'json_object'];
        }

        $startTime = microtime(true);

        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . $this->apiKey,
            'HTTP-Referer' => config('app.url', 'http://localhost:8000'),
            'X-Title' => 'AI Landing Page',
            'Content-Type' => 'application/json',
        ])
        ->timeout($timeout)
        ->post($this->baseUrl . '/chat/completions', $body);

        $durationMs = round((microtime(true) - $startTime) * 1000);

        if (!$response->successful()) {
            $status = $response->status();
            $errorBody = $response->body();
            Log::error("OpenRouter API error [{$status}] for model {$model}", ['response' => $errorBody]);
            \App\Models\AppErrorLog::logAiError(
                "OpenRouter API HTTP {$status} error for model {$model}",
                ['status' => $status, 'error' => $errorBody, 'model' => $model]
            );
            throw new Exception("OpenRouter API HTTP {$status}: {$errorBody}", $status);
        }

        $data = $response->json();
        $choice = $data['choices'][0] ?? null;

        if (!$choice || !isset($choice['message']['content'])) {
            throw new Exception("Malformed OpenRouter response from model {$model}");
        }

        $content = trim($choice['message']['content']);
        // Small models sometimes return nothing or prose; try the next one.
        if ($content === '' || ($jsonMode && !str_contains($content, '{'))) {
            throw new Exception("Unusable OpenRouter response from model {$model}");
        }
        $usage = $data['usage'] ?? [];
        $tokensInput = (int) ($usage['prompt_tokens'] ?? 0);
        $tokensOutput = (int) ($usage['completion_tokens'] ?? 0);

        Log::info("OpenRouter completion successful", [
            'model' => $model,
            'duration_ms' => $durationMs,
            'tokens_in' => $tokensInput,
            'tokens_out' => $tokensOutput,
        ]);

        return [
            'content' => $content,
            'model_used' => $data['model'] ?? $model,
            'tokens_input' => $tokensInput,
            'tokens_output' => $tokensOutput,
            'cost' => 0.0, // OpenRouter free models have 0 cost
        ];
    }
}

