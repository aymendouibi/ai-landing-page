<?php

namespace Tests\Feature;

use App\Enums\TemplateStatus;
use App\Models\Template;
use App\Services\AI\TemplateCopyExtractor;
use App\Services\Publishing\WebsiteCompilerService;
use Database\Seeders\LocalBusinessTemplatesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LocalBusinessTemplatesTest extends TestCase
{
    use RefreshDatabase;

    /** Components the renderer knows (renderer/src/components/ComponentRegistry.tsx). */
    private const RENDERABLE = [
        'hero', 'products', 'story', 'gallery', 'text', 'cta', 'features', 'benefits', 'about',
        'statistics', 'testimonials', 'reviews', 'faq', 'contact', 'visit', 'forms', 'footer', 'image',
    ];

    public function test_migrations_seed_every_local_business_template_as_free_and_published(): void
    {
        $slugs = LocalBusinessTemplatesSeeder::slugs();
        $this->assertCount(8, $slugs);

        foreach ($slugs as $slug) {
            $template = Template::with('activeVersion', 'category')->where('slug', $slug)->first();
            $this->assertNotNull($template, $slug);
            $this->assertSame(TemplateStatus::Published, $template->status);
            $this->assertTrue($template->is_public);
            $this->assertFalse($template->is_premium, "$slug must be available to free users");
            $this->assertNotNull($template->category, $slug);
            $this->assertNotEmpty($template->preview_images);
            $this->assertNotEmpty($template->activeVersion?->document['pages'][0]['sections'] ?? null, $slug);
        }
    }

    public function test_seeding_twice_does_not_duplicate_templates(): void
    {
        (new LocalBusinessTemplatesSeeder)->run();

        $this->assertSame(8, Template::whereIn('slug', LocalBusinessTemplatesSeeder::slugs())->count());
    }

    public function test_each_document_uses_known_components_unique_ids_and_compiles(): void
    {
        $compiler = app(WebsiteCompilerService::class);

        foreach (LocalBusinessTemplatesSeeder::slugs() as $slug) {
            $document = Template::where('slug', $slug)->first()->activeVersion->document;
            $sections = $document['pages'][0]['sections'];
            $ids = array_column($sections, 'id');

            $this->assertSame($ids, array_unique($ids), "$slug has duplicate section ids");
            foreach ($sections as $section) {
                $this->assertContains($section['component'], self::RENDERABLE, "$slug uses an unknown component");
            }
            $this->assertSame('hero', $sections[0]['component'], "$slug should open with a hero");

            $files = $compiler->compile($document);
            $this->assertStringContainsString(e($document['site']['name']), $files['index.html'], $slug);
        }
    }

    public function test_ai_generation_can_rewrite_their_copy(): void
    {
        $extractor = new TemplateCopyExtractor();

        foreach (LocalBusinessTemplatesSeeder::slugs() as $slug) {
            $document = Template::where('slug', $slug)->first()->activeVersion->document;
            $entries = $extractor->extract($document);

            $this->assertGreaterThan(15, count($entries), "$slug has too little rewritable copy");
            foreach ($entries as $entry) {
                $this->assertStringNotContainsString('images.unsplash.com', $entry['text'], "$slug exposes an image URL as copy");
            }
        }
    }

    public function test_they_appear_in_the_full_catalog_the_app_requests(): void
    {
        // The app asks for per_page=100 so templates past the first 20 show up.
        $this->getJson('/api/v1/templates?per_page=100')
            ->assertOk()
            ->assertJsonFragment(['name' => 'Fade & Co.'])
            ->assertJsonFragment(['name' => 'Smile Harbor Dental']);
    }

    public function test_catalog_page_size_is_capped(): void
    {
        $this->getJson('/api/v1/templates?per_page=5000')
            ->assertOk()
            ->assertJsonPath('per_page', 100);
    }
}
