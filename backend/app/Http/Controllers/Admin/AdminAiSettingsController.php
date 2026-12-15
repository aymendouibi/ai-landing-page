<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiModelConfig;
use App\Services\AI\FreeModelCatalog;
use App\Services\AI\ModelSelector;
use App\Services\AI\OpenRouterClient;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class AdminAiSettingsController extends Controller
{
    public function __construct(
        protected ModelSelector $modelSelector,
        protected OpenRouterClient $openRouterClient,
        protected FreeModelCatalog $catalog
    ) {}

    /**
     * Display AI Model & OpenRouter Configuration panel.
     */
    public function index(): View
    {
        $currentGlobalModel = $this->modelSelector->getModelForTask('document_generation');
        $resolvedModels = $this->modelSelector->getAllResolvedModels();

        $apiKeyConfigured = !empty(config('services.openrouter.api_key'));

        return view('admin.ai_settings', [
            'currentGlobalModel' => $currentGlobalModel,
            'resolvedModels' => $resolvedModels,
            'popularModels' => $this->popularModels(),
            'apiKeyConfigured' => $apiKeyConfigured,
            'apiBaseUrl' => config('services.openrouter.base_url', 'https://openrouter.ai/api/v1'),
            'envFallback' => config('services.openrouter.edit_model'),
        ]);
    }

    /**
     * The free models available right now, best first.
     */
    protected function popularModels(): array
    {
        return collect($this->catalog->ranked())
            ->take(6)
            ->values()
            ->map(fn (array $model, int $i) => [
                'id' => $model['id'],
                'name' => $model['name'],
                'provider' => ucfirst(strtok($model['id'], '/')),
                'badge' => $i === 0 ? 'Auto · Best free' : 'Free',
                'description' => 'Free model currently available on OpenRouter.',
            ])
            ->all();
    }

    /**
     * Update the active OpenRouter model used across the application.
     */
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'model' => ['required', 'string', 'max:255'],
            'task' => ['nullable', 'string', 'max:50'],
        ]);

        $task = $validated['task'] ?? 'global';
        $modelName = trim($validated['model']);

        if (!$this->catalog->isFree($modelName)) {
            return back()->withErrors(['model' => "'{$modelName}' is not a free OpenRouter model."]);
        }

        // Update or create the active config for this task
        AiModelConfig::updateOrCreate(
            ['task' => $task],
            [
                'provider' => 'openrouter',
                'model' => $modelName,
                'is_active' => true,
                'priority' => 10,
            ]
        );

        // If setting global, also update document_generation and editing for total consistency
        if ($task === 'global') {
            foreach (['document_generation', 'editing', 'remix'] as $t) {
                AiModelConfig::updateOrCreate(
                    ['task' => $t],
                    [
                        'provider' => 'openrouter',
                        'model' => $modelName,
                        'is_active' => true,
                        'priority' => 10,
                    ]
                );
            }
        }

        return back()->with('success', "OpenRouter model successfully set to '{$modelName}'. All AI generations and remixes will now use this model.");
    }

    /**
     * Test OpenRouter connection with a specific or currently configured model.
     */
    public function testConnection(Request $request): JsonResponse
    {
        $model = trim($request->input('model') ?? $this->modelSelector->getModelForTask('document_generation'));

        $startTime = microtime(true);
        try {
            $response = $this->openRouterClient->chatCompletion(
                messages: [
                    ['role' => 'system', 'content' => 'You are an AI benchmark ping. Reply in valid JSON with {"status": "ok", "message": "Pong!"}'],
                    ['role' => 'user', 'content' => 'Ping'],
                ],
                preferredModel: $model,
                jsonMode: true
            );

            $durationMs = round((microtime(true) - $startTime) * 1000);

            return response()->json([
                'success' => true,
                'model' => $response['model_used'] ?? $model,
                'duration_ms' => $durationMs,
                'tokens_input' => $response['tokens_input'] ?? 0,
                'tokens_output' => $response['tokens_output'] ?? 0,
                'message' => 'Connection verified successfully! Model responded in ' . $durationMs . 'ms.',
            ]);
        } catch (Exception $e) {
            $durationMs = round((microtime(true) - $startTime) * 1000);
            Log::error('OpenRouter model test failed', ['model' => $model, 'error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'model' => $model,
                'duration_ms' => $durationMs,
                'error' => $e->getMessage(),
            ], 422);
        }
    }
}
