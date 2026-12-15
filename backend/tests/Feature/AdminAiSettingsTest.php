<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\AI\ModelSelector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAiSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_ai_settings_and_update_openrouter_model(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $response = $this->actingAs($admin)->get('/admin/ai-settings');
        $response->assertStatus(200)
            ->assertSee('Configuration Modèle IA (OpenRouter)')
            ->assertSee('Auto · Best free');

        // Pick a specific free model
        $updateResp = $this->actingAs($admin)->post('/admin/ai-settings', [
            'model' => 'google/gemma-4-31b-it:free',
            'task' => 'global',
        ]);

        $updateResp->assertRedirect();

        // ModelSelector should now resolve it for document generation and editing
        $modelSelector = app(ModelSelector::class);
        $this->assertEquals('google/gemma-4-31b-it:free', $modelSelector->getModelForTask('document_generation'));
        $this->assertEquals('google/gemma-4-31b-it:free', $modelSelector->getModelForTask('editing'));
    }

    public function test_paid_models_are_rejected(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $this->actingAs($admin)->post('/admin/ai-settings', [
            'model' => 'anthropic/claude-3.5-sonnet',
        ])->assertSessionHasErrors('model');
    }
}
