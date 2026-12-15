<?php

namespace App\Services\AI;

use App\Models\AiModelConfig;

class ModelSelector
{
    protected const TASKS = [
        'business_analysis',
        'design_planning',
        'website_planning',
        'content_generation',
        'document_generation',
        'editing',
        'remix',
        'vision_qa',
    ];

    public function __construct(protected FreeModelCatalog $catalog) {}

    /**
     * The model for a task: the best free model OpenRouter offers right now.
     * An admin or env choice is honoured only while it is a free model, so a
     * withdrawn or paid setting can never take AI features down.
     */
    public function getModelForTask(string $task): string
    {
        $choices = [
            AiModelConfig::getForTask($task)?->model,
            AiModelConfig::getForTask('global')?->model,
            in_array($task, ['editing', 'remix'], true) ? config('services.openrouter.edit_model') : null,
        ];

        foreach ($choices as $choice) {
            if (!empty($choice) && $this->catalog->isFree((string) $choice)) {
                return (string) $choice;
            }
        }

        return $this->catalog->best();
    }

    /**
     * Get all currently resolved models mapped by task.
     *
     * @return array<string, string>
     */
    public function getAllResolvedModels(): array
    {
        $tasks = self::TASKS;
        $result = [];
        foreach ($tasks as $task) {
            $result[$task] = $this->getModelForTask($task);
        }
        return $result;
    }
}
