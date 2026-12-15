<?php

use App\Models\Template;
use Illuminate\Database\Migrations\Migration;

/**
 * After the hero, every curated template used the same centered heading, the
 * same shadowed icon cards, the same stats row and the same CTA, mostly in
 * Inter. This gives each template its own look below the hero too:
 *
 * - theme.style.cards: shadow | outline | flat | none (how cards are drawn)
 * - theme.style.align: center | left (where section headings sit)
 * - features / statistics / cta variants (list, steps, divided, split)
 * - section backgrounds (a brand band for stats, a dark CTA, ...)
 * - its own heading and body font pairing
 *
 * Only template documents change; sites already made from a template keep
 * their own copy.
 */
return new class extends Migration
{
    /**
     * slug => [cards, align, [component => variant], [component => background], [heading font, body font]]
     */
    private function styles(): array
    {
        return [
            'lumen-coffee' => ['flat', 'center', ['cta' => 'split'], [], ['Playfair Display', 'Karla']],
            'studio-marlow' => ['none', 'left', ['features' => 'list', 'statistics' => 'divided'], ['statistics' => 'default'], ['Archivo', 'Work Sans']],
            'kite-yoga' => ['flat', 'center', [], ['about' => 'surface'], ['Marcellus', 'Nunito Sans']],
            'ana-teo' => ['outline', 'center', ['features' => 'steps', 'cta' => 'split'], [], ['Playfair Display', 'Lato']],
            'devflow' => ['outline', 'left', ['features' => 'list', 'statistics' => 'divided', 'cta' => 'split'], [], ['Sora', 'IBM Plex Sans']],
            'pulse-health' => ['shadow', 'center', [], ['statistics' => 'brand'], ['Manrope', 'Manrope']],
            'marcus-vance' => ['none', 'left', ['features' => 'steps', 'cta' => 'split'], [], ['Libre Baskerville', 'Source Sans 3']],
            'kai-thorne' => ['outline', 'left', ['features' => 'list', 'statistics' => 'divided'], [], ['JetBrains Mono', 'Inter']],
            'apex-capital' => ['none', 'left', ['statistics' => 'divided'], ['statistics' => 'brand', 'cta' => 'dark'], ['Playfair Display', 'Libre Franklin']],
            'lumiere-cinema' => ['outline', 'center', ['features' => 'list', 'statistics' => 'divided', 'cta' => 'split'], [], ['Instrument Serif', 'Archivo']],
            'terrain-outdoors' => ['flat', 'left', ['cta' => 'split'], ['statistics' => 'brand'], ['Space Grotesk', 'Barlow']],
            'noor-atelier' => ['none', 'center', ['features' => 'steps', 'statistics' => 'divided'], ['cta' => 'surface'], ['Cormorant Garamond', 'Jost']],
            'vela-sailing' => ['shadow', 'left', ['features' => 'list', 'cta' => 'split'], ['statistics' => 'brand'], ['DM Serif Display', 'DM Sans']],
            'ora-mindful' => ['flat', 'center', [], ['cta' => 'surface'], ['Quicksand', 'Nunito']],
            'brightnest-cleaning' => ['shadow', 'center', [], ['statistics' => 'brand'], ['Poppins', 'Rubik']],
            'fade-and-co-barbers' => ['outline', 'left', [], [], ['Oswald', 'Roboto']],
            'forge-strength-studio' => ['none', 'left', ['statistics' => 'divided', 'cta' => 'split'], [], ['Barlow Condensed', 'Barlow']],
            'fornaio-pizzeria' => ['flat', 'center', [], [], ['Lora', 'Lato']],
            'golden-crumb-bakery' => ['flat', 'left', ['cta' => 'split'], [], ['Fraunces', 'Karla']],
            'hearth-realty' => ['outline', 'left', ['statistics' => 'divided'], ['statistics' => 'surface'], ['Playfair Display', 'Mulish']],
            'iris-lane-photography' => ['none', 'left', [], [], ['Cormorant Garamond', 'Work Sans']],
            'smile-harbor-dental' => ['shadow', 'center', ['features' => 'list'], ['about' => 'surface'], ['DM Sans', 'DM Sans']],
        ];
    }

    public function up(): void
    {
        foreach ($this->styles() as $slug => [$cards, $align, $variants, $backgrounds, [$heading, $body]]) {
            $template = Template::with('activeVersion')->where('slug', $slug)->first();
            $version = $template?->activeVersion;
            $document = $version?->document;
            if (!is_array($document) || empty($document['pages'][0]['sections'])) {
                continue;
            }

            foreach ($document['pages'][0]['sections'] as &$section) {
                $component = $section['component'] ?? null;
                if (isset($variants[$component])) {
                    $section['variant'] = $variants[$component];
                }
                if (isset($backgrounds[$component])) {
                    $section['styles']['background'] = $backgrounds[$component];
                }
            }
            unset($section);

            $document['site']['theme']['style'] = ['cards' => $cards, 'align' => $align];
            $document['site']['theme']['typography']['headingFamily'] = $heading;
            $document['site']['theme']['typography']['bodyFamily'] = $body;
            $document['site']['settings']['googleFonts'] = array_values(array_unique([$heading, $body]));

            $version->document = $document;
            $version->design_tokens = $document['site']['theme'];
            $version->save();
        }
    }

    public function down(): void
    {
        // Style-only change; the previous shared look is not restored.
    }
};
