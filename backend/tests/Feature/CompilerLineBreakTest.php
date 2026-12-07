<?php

namespace Tests\Feature;

use App\Models\TemplateVersion;
use App\Services\Publishing\WebsiteCompilerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompilerLineBreakTest extends TestCase
{
    use RefreshDatabase;

    public function test_br_tags_in_headlines_render_as_line_breaks_not_escaped_text(): void
    {
        $document = TemplateVersion::query()->firstOrFail()->document;

        $replaced = false;
        foreach ($document['pages'][0]['sections'] as $i => $section) {
            if (($section['component'] ?? null) === 'hero') {
                $document['pages'][0]['sections'][$i]['props']['headline'] = 'Wood-fired craft.<br>Seasonal reverence.<BR />Done';
                $replaced = true;
                break;
            }
        }
        $this->assertTrue($replaced, 'Seeded template should contain a hero section');

        $html = app(WebsiteCompilerService::class)->compile($document)['index.html'];

        $this->assertStringNotContainsString('&lt;br', $html);
        $this->assertStringContainsString("Wood-fired craft.\nSeasonal reverence.\nDone", $html);
    }
}
