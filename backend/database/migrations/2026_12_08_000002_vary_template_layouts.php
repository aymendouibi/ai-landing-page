<?php

use App\Models\Template;
use Illuminate\Database\Migrations\Migration;

/**
 * Most curated templates opened with the same centered hero and the same card
 * grids, so the catalog looked like one design in different colours. This
 * gives each one its own layout using the renderer's variants: a full-photo
 * hero, a split hero (photo right or left), a big-type minimal hero, price
 * lists, photo mosaics and theme shape (sharp or soft corners, capitals).
 *
 * Only the template documents change. Sites already made from a template keep
 * their own copy and are not touched.
 */
return new class extends Migration
{
    private const SHARP = ['small' => '0px', 'medium' => '2px', 'large' => '2px'];

    private const SOFT = ['small' => '0.5rem', 'medium' => '1.25rem', 'large' => '1.75rem'];

    private const PILL = ['small' => '0.75rem', 'medium' => '999px', 'large' => '1.5rem'];

    /**
     * slug => [hero variant, other section variants, corner radius, capital headings]
     */
    private function layouts(): array
    {
        return [
            'lumen-coffee' => ['split_image', ['products' => 'menu'], self::SOFT, false],
            'studio-marlow' => ['fullbleed', ['about' => 'image_right'], self::SHARP, true],
            'kite-yoga' => ['split_reverse', ['products' => 'menu'], self::PILL, false],
            'ana-teo' => ['fullbleed', ['about' => 'image_right'], self::SOFT, false],
            'devflow' => ['split_image', [], null, false],
            'pulse-health' => ['centered', [], self::PILL, false],
            'marcus-vance' => ['split_reverse', ['about' => 'image_right'], null, false],
            'kai-thorne' => ['minimal', [], self::SHARP, false],
            'apex-capital' => ['centered', [], self::SHARP, false],
            'aura-botanicals-modern' => ['split_reverse', [], self::SOFT, false],
            'vaultpay-modern' => ['split_image', [], self::PILL, false],
            'mono-studio-modern' => ['minimal', [], self::SHARP, true],
            'solstice-culinary-modern' => ['fullbleed', ['products' => 'menu'], self::SOFT, false],
            'lumiere-cinema' => ['fullbleed', [], self::SHARP, true],
            'terrain-outdoors' => ['fullbleed', [], self::SOFT, true],
            'noor-atelier' => ['split_reverse', [], self::SHARP, false],
            'vela-sailing' => ['split_image', [], null, false],
            'ora-mindful' => ['centered', [], self::PILL, false],
        ];
    }

    public function up(): void
    {
        foreach ($this->layouts() as $slug => [$hero, $variants, $radius, $upper]) {
            $template = Template::with('activeVersion')->where('slug', $slug)->first();
            $version = $template?->activeVersion;
            $document = $version?->document;
            if (!is_array($document) || empty($document['pages'][0]['sections'])) {
                continue;
            }

            foreach ($document['pages'][0]['sections'] as &$section) {
                $component = $section['component'] ?? null;
                if ($component === 'hero') {
                    // A full-photo hero needs a photo; keep the old layout otherwise.
                    $hasImage = !empty($section['props']['image']);
                    if ($hero === 'centered') {
                        unset($section['variant']);
                    } elseif ($hero !== 'fullbleed' || $hasImage) {
                        $section['variant'] = $hero;
                    }
                } elseif (isset($variants[$component])) {
                    $section['variant'] = $variants[$component];
                }
            }
            unset($section);

            if ($radius !== null) {
                $document['site']['theme']['spacing']['borderRadius'] = $radius;
            }
            if ($upper) {
                $document['site']['theme']['typography']['headingCase'] = 'upper';
            }

            $version->document = $document;
            $version->design_tokens = $document['site']['theme'] ?? $version->design_tokens;
            $version->save();
        }
    }

    public function down(): void
    {
        // Layout-only change; the previous centered layouts are not restored.
    }
};
