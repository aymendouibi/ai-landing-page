<?php

namespace Tests\Feature;

use App\Enums\TemplateStatus;
use App\Models\Project;
use App\Models\Template;
use App\Models\TemplateVersion;
use App\Models\User;
use App\Models\Website;
use App\Services\AI\OpenRouterClient;
use App\Services\AI\TemplateCopyExtractor;
use App\Services\Documents\DefaultDocumentFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class TemplateFirstGenerationTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->project = Project::create(['user_id' => $this->user->id, 'name' => 'Gen']);
        // Migrations seed the curated catalog; each test builds its own.
        TemplateVersion::query()->delete();
        Template::query()->delete();
    }

    protected function templateDocument(string $name, string $background): array
    {
        $doc = DefaultDocumentFactory::createDefault($name);
        $doc['site']['theme']['colors']['background'] = $background;
        $doc['pages'][0]['sections'][0]['props']['headline'] = "{$name} headline";
        $doc['pages'][0]['sections'][0]['props']['ctaLink'] = 'https://resy.com/solstice';
        $doc['pages'][0]['sections'][0]['props']['image'] = ['src' => 'https://images.unsplash.com/photo-1?w=800', 'alt' => 'Dining room'];
        $doc['pages'][0]['sections'][] = [
            'id' => 'sec_reviews',
            'component' => 'testimonials',
            'variant' => 'cards_grid',
            'order' => 9,
            'visible' => true,
            'props' => [
                'title' => 'Guests love us',
                'items' => [['quote' => 'Best dinner ever', 'author' => 'Jane Doe', 'role' => 'Guest']],
            ],
            'styles' => [],
            'responsive' => [],
        ];

        return $doc;
    }

    protected function makeTemplate(string $name, string $industry, string $background, bool $premium = false): Template
    {
        $template = Template::create([
            'name' => $name,
            'slug' => \Illuminate\Support\Str::slug($name) . '-test',
            'industry' => $industry,
            'is_public' => true,
            'is_premium' => $premium,
            'status' => TemplateStatus::Published,
        ]);
        TemplateVersion::create([
            'template_id' => $template->id,
            'version_number' => 1,
            'document' => $this->templateDocument($name, $background),
            'is_active' => true,
        ]);

        return $template;
    }

    /**
     * Answers the copy prompt by prefixing every text, so tests can see that
     * every extracted text was replaced.
     */
    protected function mockAi(string $templateKey, bool $answerCopy = true): void
    {
        $mock = Mockery::mock(OpenRouterClient::class);
        $mock->shouldReceive('chatCompletion')
            ->twice()
            ->andReturnUsing(function (array $messages) use ($templateKey, $answerCopy) {
                $user = $messages[1]['content'];
                if (str_contains($user, 'Template catalog')) {
                    return ['content' => json_encode([
                        'template' => $templateKey,
                        'business_name' => 'Maison Levain',
                        'industry' => 'Bakery',
                        'language_code' => 'fr',
                    ]), 'model_used' => 'test', 'tokens_input' => 10, 'tokens_output' => 10];
                }

                preg_match('/(\{\s*"c0"[\s\S]*\})\s*\n\nRespond/', $user, $m);
                $items = json_decode($m[1], true);
                $texts = [];
                foreach ($items as $key => $item) {
                    $texts[$key] = 'NEW ' . $item['text'];
                }

                return ['content' => json_encode(['texts' => $answerCopy ? $texts : []]), 'model_used' => 'test', 'tokens_input' => 10, 'tokens_output' => 10];
            });
        $this->app->instance(OpenRouterClient::class, $mock);
    }

    protected function generate(array $extra = [])
    {
        return $this->actingAs($this->user, 'sanctum')->postJson('/api/v1/ai/generate', array_merge([
            'project_id' => $this->project->id,
            'prompt' => 'Une boulangerie au levain à Lyon',
            'style' => 'clean',
            'language' => 'Français',
            'sync' => true,
        ], $extra));
    }

    public function test_generation_starts_from_the_chosen_template_and_rewrites_its_copy(): void
    {
        $this->makeTemplate('Solstice', 'Restaurant', '#16120F');
        $chosen = $this->makeTemplate('Lumen Coffee', 'Cafe', '#FFFFFF');

        // Catalog keys follow featured/use_count order, then insertion: Solstice = t1, Lumen = t2.
        $this->mockAi('t2');

        $response = $this->generate();
        $response->assertStatus(201);

        $doc = Website::findOrFail($response->json('website_id'))->document;
        $hero = $doc['pages'][0]['sections'][0];

        $this->assertSame('Maison Levain', $doc['site']['name']);
        $this->assertSame('NEW Lumen Coffee headline', $hero['props']['headline']);
        $this->assertSame('#FFFFFF', $doc['site']['theme']['colors']['background'], 'theme comes from the template');
        $this->assertSame('https://images.unsplash.com/photo-1?w=800', $hero['props']['image']['src'], 'images are kept');
        $this->assertSame('NEW Dining room', $hero['props']['image']['alt']);
        $this->assertSame('#contact', $hero['props']['ctaLink'], 'links to the template business are removed');
        $this->assertSame('fr', $doc['site']['settings']['language']);

        $reviews = collect($doc['pages'][0]['sections'])->firstWhere('component', 'testimonials');
        $this->assertFalse($reviews['visible'], 'reviews are hidden rather than invented');
        $this->assertSame('Jane Doe', $reviews['props']['items'][0]['author'], 'reviews are not rewritten');

        $this->assertSame(1, $chosen->fresh()->use_count);
    }

    public function test_free_users_never_get_premium_templates(): void
    {
        $this->makeTemplate('Premium Villa', 'Real estate', '#000000', premium: true);
        $this->makeTemplate('Free Bakery', 'Bakery', '#FFFFFF');

        // Only the free template is in the catalog, so it is t1.
        $this->mockAi('t1');

        $response = $this->generate();
        $response->assertStatus(201);

        $doc = Website::findOrFail($response->json('website_id'))->document;
        $this->assertSame('NEW Free Bakery headline', $doc['pages'][0]['sections'][0]['props']['headline']);
    }

    public function test_unknown_template_key_falls_back_to_a_keyword_match(): void
    {
        $this->makeTemplate('Solstice', 'Restaurant', '#16120F');
        $this->makeTemplate('Levain Bakery', 'Bakery boulangerie', '#FFFFFF');

        $this->mockAi('t99');

        $response = $this->generate(['prompt' => 'A small boulangerie selling sourdough']);
        $response->assertStatus(201);

        $doc = Website::findOrFail($response->json('website_id'))->document;
        $this->assertSame('NEW Levain Bakery headline', $doc['pages'][0]['sections'][0]['props']['headline']);
    }

    public function test_incomplete_copy_fails_instead_of_showing_the_template_business(): void
    {
        $this->makeTemplate('Solstice', 'Restaurant', '#16120F');
        $this->mockAi('t1', answerCopy: false);

        $this->generate()->assertStatus(500);
        $this->assertSame(0, Website::count());
    }

    public function test_the_template_phone_and_email_never_reach_the_new_site(): void
    {
        $doc = $this->templateDocument('Solstice', '#000000');
        $doc['pages'][0]['sections'][] = ['id' => 'sec_visit', 'component' => 'visit', 'props' => [
            'phone' => '(503) 555-0192',
            'email' => 'hello@solstice.test',
        ]];
        $extractor = new TemplateCopyExtractor();
        $visit = fn (string $prompt) => collect($extractor->replaceContactDetails($doc, $prompt)['pages'][0]['sections'])
            ->firstWhere('id', 'sec_visit')['props'];

        $this->assertSame(['phone' => '', 'email' => ''], $visit('A bakery open since 2016 - 2020 was hard'));
        $this->assertSame(
            ['phone' => '+213 555 12 34 56', 'email' => 'bonjour@levain.dz'],
            $visit('Call +213 555 12 34 56 or write to bonjour@levain.dz.')
        );
        $this->assertSame('0555123456', $visit('Appelez le 0555123456')['phone']);
    }

    public function test_extractor_skips_media_links_and_styling(): void
    {
        $doc = $this->templateDocument('Solstice', '#000000');
        $wheres = collect((new TemplateCopyExtractor())->extract($doc))->pluck('where');

        $this->assertContains('hero.headline', $wheres);
        $this->assertContains('hero.image.alt', $wheres);
        $this->assertNotContains('hero.ctaLink', $wheres);
        $this->assertNotContains('hero.image.src', $wheres);
        $this->assertFalse($wheres->contains(fn ($w) => str_starts_with($w, 'testimonials')));
    }
}
