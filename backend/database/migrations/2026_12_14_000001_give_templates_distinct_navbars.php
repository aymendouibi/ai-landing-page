<?php

use App\Models\Template;
use Illuminate\Database\Migrations\Migration;

/**
 * Every curated template had the same top bar (white, logo in the brand
 * colour on the left). navigation.style now picks one of several looks:
 * solid | minimal | centered | brand | dark (renderer Navbar getNavLook,
 * WebsiteCompilerService nav-*). Only template documents change; sites already
 * made from a template keep their own copy.
 */
return new class extends Migration
{
    private function styles(): array
    {
        return [
            'lumen-coffee' => 'centered',
            'studio-marlow' => 'minimal',
            'kite-yoga' => 'centered',
            'ana-teo' => 'minimal',
            'devflow' => 'dark',
            'pulse-health' => 'brand',
            'marcus-vance' => 'minimal',
            'kai-thorne' => 'dark',
            'apex-capital' => 'dark',
            'lumiere-cinema' => 'dark',
            'terrain-outdoors' => 'brand',
            'noor-atelier' => 'centered',
            'vela-sailing' => 'brand',
            'ora-mindful' => 'centered',
            'brightnest-cleaning' => 'brand',
            'fade-and-co-barbers' => 'dark',
            'forge-strength-studio' => 'dark',
            'fornaio-pizzeria' => 'brand',
            'golden-crumb-bakery' => 'centered',
            'hearth-realty' => 'minimal',
            'iris-lane-photography' => 'centered',
            'smile-harbor-dental' => 'solid',
        ];
    }

    public function up(): void
    {
        foreach ($this->styles() as $slug => $style) {
            $template = Template::with('activeVersion')->where('slug', $slug)->first();
            $version = $template?->activeVersion;
            $document = $version?->document;
            if (!is_array($document) || !isset($document['navigation']) || !is_array($document['navigation'])) {
                continue;
            }

            $document['navigation']['style'] = $style;
            $version->document = $document;
            $version->save();
        }
    }

    public function down(): void
    {
        // Style-only change; the previous shared navbar is not restored.
    }
};
