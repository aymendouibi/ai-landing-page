<?php

namespace App\Services\AI;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Keeps a ranked list of the free chat models OpenRouter currently offers, so
 * the app never depends on one hard-coded model that can be withdrawn.
 */
class FreeModelCatalog
{
    /** Router that picks any available free model; always the last resort. */
    public const ANY_FREE = 'openrouter/free';

    /** Used only when the model list can't be fetched. */
    protected const OFFLINE_MODELS = [
        'nvidia/nemotron-3.5-super-vl:free',
        'nvidia/nemotron-3-ultra-550b-a55b:free',
        'google/gemma-4-31b-it:free',
    ];

    protected const CACHE_KEY = 'ai.free_models';
    /** Set while the cached list came from OpenRouter, not OFFLINE_MODELS. */
    protected const LIVE_KEY = 'ai.free_models.live';
    protected const CACHE_SECONDS = 3600;
    protected const COOLDOWN_SECONDS = 600;

    /**
     * Free models, best first. Models that failed recently go to the back.
     *
     * @return array<array{id: string, name: string, score: float, max_output: ?int, json: bool, reasoning: ?string}>
     */
    public function ranked(): array
    {
        $models = Cache::get(self::CACHE_KEY);
        if (!$models) {
            $models = $this->fetch();
            if ($models) {
                Cache::put(self::CACHE_KEY, $models, self::CACHE_SECONDS);
                Cache::put(self::LIVE_KEY, true, self::CACHE_SECONDS);
            } else {
                Cache::forget(self::LIVE_KEY);
                $models = array_map(fn (string $id) => $this->unknown($id), self::OFFLINE_MODELS);
                // Don't hit a failing endpoint on every request.
                Cache::put(self::CACHE_KEY, $models, 300);
            }
        }

        [$cooling, $ready] = collect($models)
            ->partition(fn (array $m) => Cache::has($this->cooldownKey($m['id'])));

        return $ready->concat($cooling)->values()->all();
    }

    /** @return array<string> */
    public function ids(): array
    {
        return array_column($this->ranked(), 'id');
    }

    public function best(): string
    {
        return $this->ids()[0] ?? self::ANY_FREE;
    }

    /**
     * Whether a model may be used. While the live list is known, only models
     * on it count, so a withdrawn ":free" model pinned in the admin settings or
     * env is skipped instead of failing every request.
     */
    public function isFree(string $model): bool
    {
        if ($model === self::ANY_FREE || in_array($model, $this->ids(), true)) {
            return true;
        }

        return !Cache::has(self::LIVE_KEY) && str_ends_with($model, ':free');
    }

    /** Drop the cached list so the next request reads OpenRouter's current one. */
    public function refresh(): void
    {
        Cache::forget(self::CACHE_KEY);
        Cache::forget(self::LIVE_KEY);
    }

    /** What we know about a model's capabilities. */
    public function find(string $id): array
    {
        foreach ($this->ranked() as $model) {
            if ($model['id'] === $id) {
                return $model;
            }
        }

        return $this->unknown($id);
    }

    public function markFailed(string $id): void
    {
        Cache::put($this->cooldownKey($id), true, self::COOLDOWN_SECONDS);
    }

    protected function cooldownKey(string $id): string
    {
        return 'ai.model_cooldown.' . md5($id);
    }

    protected function unknown(string $id): array
    {
        return ['id' => $id, 'name' => $id, 'score' => 0.0, 'max_output' => null, 'json' => false, 'reasoning' => null];
    }

    protected function fetch(): array
    {
        try {
            $baseUrl = (string) config('services.openrouter.base_url', 'https://openrouter.ai/api/v1');
            $response = Http::timeout(8)->get($baseUrl . '/models');
            if (!$response->successful()) {
                return [];
            }

            return collect($response->json('data', []))
                ->filter(fn (array $m) => $this->usable($m))
                ->map(fn (array $m) => $this->describe($m))
                ->sortBy([['score', 'desc'], ['created', 'desc']])
                ->values()
                ->all();
        } catch (Throwable $e) {
            Log::warning('Could not load the OpenRouter model list: ' . $e->getMessage());

            return [];
        }
    }

    protected function usable(array $m): bool
    {
        $id = (string) ($m['id'] ?? '');
        $pricing = $m['pricing'] ?? [];
        $parameters = $m['supported_parameters'] ?? [];
        $maxOutput = $m['top_provider']['max_completion_tokens'] ?? null;
        $expires = $m['expiration_date'] ?? null;

        return $id !== self::ANY_FREE
            // "~" ids are aliases; "stealth/" providers keep what you send them.
            && !str_starts_with($id, '~')
            && !str_starts_with($id, 'stealth/')
            && !preg_match('/guard|safety|moderation|embed|toolcall/i', $id)
            && (string) ($pricing['prompt'] ?? '') === '0'
            && (string) ($pricing['completion'] ?? '') === '0'
            && ($m['architecture']['output_modalities'] ?? []) === ['text']
            && (int) ($m['context_length'] ?? 0) >= 32000
            && ($maxOutput === null || $maxOutput >= 4000)
            && ($expires === null || strtotime((string) $expires) > time())
            && (in_array('response_format', $parameters, true) || in_array('reasoning', $parameters, true));
    }

    protected function describe(array $m): array
    {
        $json = in_array('response_format', $m['supported_parameters'] ?? [], true);
        $reasoning = empty($m['reasoning'])
            ? null
            : (($m['reasoning']['mandatory'] ?? false) ? 'mandatory' : 'optional');

        // Artificial Analysis score where OpenRouter publishes one; unrated
        // models sit among the small ones. Models that can't skip reasoning are
        // slow and spend the output budget on it, so they rank a bit lower.
        $score = (float) ($m['benchmarks']['artificial_analysis']['intelligence_index'] ?? 5);
        $score += $json ? 0.5 : 0;
        $score -= $reasoning === 'mandatory' ? 2 : 0;

        return [
            'id' => $m['id'],
            'name' => (string) ($m['name'] ?? $m['id']),
            'score' => $score,
            'created' => (int) ($m['created'] ?? 0),
            'max_output' => $m['top_provider']['max_completion_tokens'] ?? null,
            'json' => $json,
            'reasoning' => $reasoning,
        ];
    }
}
