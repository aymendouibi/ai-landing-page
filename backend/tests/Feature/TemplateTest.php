<?php

namespace Tests\Feature;

use App\Enums\TemplateStatus;
use App\Models\Project;
use App\Models\Template;
use App\Models\TemplateCategory;
use App\Models\TemplateVersion;
use App\Models\User;
use App\Services\Documents\DefaultDocumentFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TemplateTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Project $project;
    protected TemplateCategory $category;
    protected Template $template;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->project = Project::create([
            'user_id' => $this->user->id,
            'name' => 'Demo Project',
        ]);

        $this->category = TemplateCategory::create([
            'name' => 'Restaurants',
            'slug' => 'restaurants',
            'sort_order' => 1,
        ]);

        $this->template = Template::create([
            'category_id' => $this->category->id,
            'name' => 'Gourmet Bistro',
            'slug' => 'gourmet-bistro',
            'description' => 'A cozy dining experience.',
            'industry' => 'Restaurant',
            'status' => TemplateStatus::Published,
            'license_type' => 'internal',
            'use_count' => 10,
        ]);

        $doc = DefaultDocumentFactory::createDefault('Gourmet Bistro');
        TemplateVersion::create([
            'template_id' => $this->template->id,
            'version' => 1,
            'document' => $doc,
            'is_active' => true,
        ]);
    }

    public function test_anyone_can_list_template_categories(): void
    {
        $response = $this->getJson('/api/v1/templates/categories');

        $response->assertStatus(200)
            ->assertJsonFragment(['name' => 'Restaurants']);
    }

    public function test_anyone_can_browse_published_templates(): void
    {
        // Seeded templates fill the first default page; the app requests the
        // whole catalog the same way.
        $response = $this->getJson('/api/v1/templates?per_page=100');

        $response->assertStatus(200)
            ->assertJsonFragment(['name' => 'Gourmet Bistro']);
    }

    public function test_anyone_can_view_single_published_template_with_document(): void
    {
        $response = $this->getJson("/api/v1/templates/{$this->template->id}");

        $response->assertStatus(200)
            ->assertJsonPath('template.name', 'Gourmet Bistro')
            ->assertJsonStructure([
                'template' => [
                    'id',
                    'name',
                    'active_version' => ['document'],
                ],
            ]);
    }

    public function test_user_can_use_template_to_create_website(): void
    {
        $response = $this->actingAs($this->user, 'sanctum')
            ->postJson("/api/v1/templates/{$this->template->id}/use", [
                'project_id' => $this->project->id,
                'name' => 'Luigi Italian Table',
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('website.name', 'Luigi Italian Table')
            ->assertJsonPath('website.revision_number', 1)
            ->assertJsonPath('website.document.site.name', 'Luigi Italian Table');

        $this->assertDatabaseHas('websites', [
            'name' => 'Luigi Italian Table',
            'project_id' => $this->project->id,
        ]);

        // Template usage count should be incremented
        $this->assertEquals(11, $this->template->fresh()->use_count);
    }

    public function test_using_a_template_applies_the_chosen_colours_and_fonts(): void
    {
        $response = $this->actingAs($this->user, 'sanctum')
            ->postJson("/api/v1/templates/{$this->template->id}/use", [
                'project_id' => $this->project->id,
                'name' => 'Sage & Stone',
                'theme' => [
                    'colors' => [
                        'primary' => '#4F6B4A',
                        'background' => '#F7F7F2',
                        'accent' => 'javascript:alert(1)',
                        'text' => ['primary' => '#263024'],
                    ],
                    'typography' => ['headingFamily' => 'Fraunces', 'bodyFamily' => 'Karla'],
                ],
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('website.document.site.theme.colors.primary', '#4F6B4A')
            ->assertJsonPath('website.document.site.theme.colors.background', '#F7F7F2')
            ->assertJsonPath('website.document.site.theme.colors.text.primary', '#263024')
            ->assertJsonPath('website.document.site.theme.typography.headingFamily', 'Fraunces')
            ->assertJsonPath('website.document.site.settings.googleFonts', ['Fraunces', 'Karla']);

        $this->assertNotSame(
            'javascript:alert(1)',
            $response->json('website.document.site.theme.colors.accent')
        );
    }

    public function test_using_a_template_in_another_language_translates_its_text(): void
    {
        $client = \Mockery::mock(\App\Services\AI\OpenRouterClient::class);
        $client->shouldReceive('chatCompletion')->once()->andReturnUsing(function (array $messages) {
            preg_match_all('/"(c\d+)":/', $messages[1]['content'], $m);
            $texts = [];
            foreach ($m[1] as $key) {
                $texts[$key] = "FR {$key}";
            }

            return ['content' => json_encode(['texts' => $texts]), 'model_used' => 'test:free', 'tokens_input' => 1, 'tokens_output' => 1, 'cost' => 0.0];
        });
        $this->app->instance(\App\Services\AI\OpenRouterClient::class, $client);

        $response = $this->actingAs($this->user, 'sanctum')
            ->postJson("/api/v1/templates/{$this->template->id}/use", [
                'project_id' => $this->project->id,
                'name' => 'Chez Luigi',
                'language' => 'fr',
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('translated', true)
            ->assertJsonPath('website.document.site.settings.language', 'fr')
            ->assertJsonPath('website.document.site.name', 'Chez Luigi');
        $this->assertSame('FR c0', $response->json('website.document.navigation.items.0.label'));
        $this->assertStringNotContainsString('"headline":"Welcome', json_encode($response->json('website.document.pages')));
    }

    public function test_a_failed_translation_still_makes_the_site_and_says_so(): void
    {
        $client = \Mockery::mock(\App\Services\AI\OpenRouterClient::class);
        $client->shouldReceive('chatCompletion')->andThrow(new \Exception('All OpenRouter models failed.'));
        $this->app->instance(\App\Services\AI\OpenRouterClient::class, $client);

        $response = $this->actingAs($this->user, 'sanctum')
            ->postJson("/api/v1/templates/{$this->template->id}/use", [
                'project_id' => $this->project->id,
                'name' => 'Dar Salam',
                'language' => 'ar',
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('translated', false)
            ->assertJsonPath('website.document.site.settings.language', 'ar')
            ->assertJsonPath('website.document.site.settings.direction', 'rtl');
    }
}

