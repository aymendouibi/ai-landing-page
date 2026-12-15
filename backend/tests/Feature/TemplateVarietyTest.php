<?php

namespace Tests\Feature;

use App\Enums\TemplateStatus;
use App\Models\Template;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The catalog should not look like one design in different colours: the
 * curated templates must open with a mix of hero layouts.
 */
class TemplateVarietyTest extends TestCase
{
    use RefreshDatabase;

    private const KNOWN_HERO_LAYOUTS = ['centered', 'split_image', 'split_reverse', 'minimal', 'fullbleed'];

    public function test_published_templates_use_a_mix_of_hero_layouts(): void
    {
        $layouts = Template::with('activeVersion')
            ->where('status', TemplateStatus::Published)
            ->get()
            ->map(function (Template $t) {
                $hero = collect($t->activeVersion?->document['pages'][0]['sections'] ?? [])
                    ->firstWhere('component', 'hero');

                return in_array($hero['variant'] ?? 'centered', self::KNOWN_HERO_LAYOUTS, true)
                    ? ($hero['variant'] ?? 'centered')
                    : 'centered';
            });

        $counts = $layouts->countBy();

        $this->assertGreaterThanOrEqual(5, $counts->count(), 'every hero layout should be used');
        $this->assertLessThanOrEqual(
            (int) ceil($layouts->count() * 0.35),
            $counts->max(),
            'one hero layout dominates the catalog: ' . json_encode($counts)
        );
    }

    public function test_full_photo_heroes_always_have_a_photo(): void
    {
        foreach (Template::with('activeVersion')->get() as $template) {
            $hero = collect($template->activeVersion?->document['pages'][0]['sections'] ?? [])
                ->firstWhere('component', 'hero');
            if (($hero['variant'] ?? null) === 'fullbleed') {
                $this->assertNotEmpty($hero['props']['image']['src'] ?? null, $template->slug);
            }
        }
    }

    public function test_every_template_has_its_own_look_below_the_hero(): void
    {
        $templates = Template::with('activeVersion')
            ->where('status', TemplateStatus::Published)
            ->get();

        $fingerprints = $templates->mapWithKeys(function (Template $t) {
            $document = $t->activeVersion?->document ?? [];
            $theme = $document['site']['theme'] ?? [];
            $sections = collect($document['pages'][0]['sections'] ?? []);
            $variant = fn (string $c) => $sections->firstWhere('component', $c)['variant'] ?? '-';

            return [$t->slug => implode('|', [
                $variant('hero'),
                $theme['style']['cards'] ?? 'shadow',
                $theme['style']['align'] ?? 'center',
                $variant('features'),
                $theme['typography']['headingFamily'] ?? 'Inter',
                $theme['typography']['bodyFamily'] ?? 'Inter',
            ])];
        });

        $this->assertSame(
            $fingerprints->count(),
            $fingerprints->unique()->count(),
            'two templates share the same look: ' . json_encode($fingerprints->duplicates())
        );

        $cardStyles = $templates->map(fn (Template $t) => $t->activeVersion?->document['site']['theme']['style']['cards'] ?? 'shadow')->countBy();
        $this->assertGreaterThanOrEqual(4, $cardStyles->count(), 'all card styles should be used');

        $fontPairs = $templates->map(fn (Template $t) => json_encode($t->activeVersion?->document['site']['theme']['typography'] ?? []))->unique();
        $this->assertGreaterThanOrEqual((int) ceil($templates->count() * 0.8), $fontPairs->count(), 'too many templates share a font pairing');
    }

    public function test_published_sites_load_the_theme_fonts(): void
    {
        $template = Template::with('activeVersion')->where('slug', 'kite-yoga')->firstOrFail();
        $files = app(\App\Services\Publishing\WebsiteCompilerService::class)->compile($template->activeVersion->document);

        $this->assertStringContainsString('family=Marcellus', $files['index.html']);
        $this->assertStringContainsString('class="cards-flat align-center"', $files['index.html']);
    }
}
