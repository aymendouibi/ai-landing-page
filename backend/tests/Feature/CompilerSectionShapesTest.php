<?php

namespace Tests\Feature;

use App\Services\Documents\DefaultDocumentFactory;
use App\Services\Publishing\WebsiteCompilerService;
use Tests\TestCase;

/**
 * The published site must show what the editor shows, for the prop shapes
 * the editor and renderer actually save.
 */
class CompilerSectionShapesTest extends TestCase
{
    private function compileSections(array $sections): string
    {
        $doc = DefaultDocumentFactory::createDefault('Shape Test');
        $doc['pages'][0]['sections'] = $sections;

        return app(WebsiteCompilerService::class)->compile($doc)['index.html'];
    }

    public function test_feature_icon_names_become_svg_and_emoji_stay_text(): void
    {
        $html = $this->compileSections([[
            'id' => 'sec_f', 'component' => 'features', 'props' => ['items' => [
                ['icon' => 'scissors', 'title' => 'Cuts', 'description' => 'd'],
                ['icon' => 'ShieldCheck', 'title' => 'Safe', 'description' => 'd'],
                ['icon' => '💎', 'title' => 'Gems', 'description' => 'd'],
            ]],
        ]]);

        $this->assertStringNotContainsString('>scissors<', preg_replace('/\s+/', '', $html));
        $this->assertGreaterThanOrEqual(2, substr_count($html, '<svg'));
        $this->assertStringContainsString('💎', $html);
    }

    public function test_about_section_accepts_image_object_and_shows_highlights(): void
    {
        $html = $this->compileSections([[
            'id' => 'sec_a', 'component' => 'about', 'props' => [
                'headline' => 'Our story',
                'description' => 'Body',
                'highlights' => ['Open late', 'Family run'],
                'image' => ['src' => 'https://example.com/a.jpg', 'alt' => 'Shop front'],
            ],
        ]]);

        $this->assertStringContainsString('src="https://example.com/a.jpg"', $html);
        $this->assertStringContainsString('alt="Shop front"', $html);
        $this->assertStringContainsString('Family run', $html);
    }

    public function test_about_section_still_accepts_a_plain_image_url(): void
    {
        $html = $this->compileSections([[
            'id' => 'sec_a', 'component' => 'story', 'props' => [
                'headline' => 'Story', 'image' => 'https://example.com/old.jpg',
            ],
        ]]);

        $this->assertStringContainsString('src="https://example.com/old.jpg"', $html);
    }

    public function test_gallery_uses_the_photos_saved_in_items(): void
    {
        $html = $this->compileSections([[
            'id' => 'sec_g', 'component' => 'gallery', 'props' => [
                'title' => 'Work',
                'items' => [['src' => 'https://example.com/g1.jpg', 'caption' => 'One', 'alt' => 'First photo']],
            ],
        ]]);

        $this->assertStringContainsString('src="https://example.com/g1.jpg"', $html);
        $this->assertStringContainsString('alt="First photo"', $html);
        $this->assertStringNotContainsString('photo-1554118811', $html, 'placeholder photos shown instead of the user\'s');
    }

    public function test_layout_variants_match_the_editor(): void
    {
        $html = $this->compileSections([
            ['id' => 'h', 'component' => 'hero', 'variant' => 'fullbleed', 'props' => [
                'headline' => 'Big photo', 'image' => ['src' => 'https://example.com/hero.jpg', 'alt' => 'Shop'],
            ]],
            ['id' => 'p', 'component' => 'products', 'variant' => 'menu', 'props' => [
                'title' => 'Menu', 'items' => [['name' => 'Margherita', 'price' => '$14', 'description' => 'Tomato']],
            ]],
            ['id' => 'g', 'component' => 'gallery', 'variant' => 'mosaic', 'props' => [
                'items' => [['src' => 'https://example.com/1.jpg'], ['src' => 'https://example.com/2.jpg']],
            ]],
            ['id' => 'f', 'component' => 'features', 'variant' => 'steps', 'props' => [
                'items' => [['title' => 'Book'], ['title' => 'Relax']],
            ]],
            ['id' => 's', 'component' => 'statistics', 'props' => ['items' => [['value' => '4.9★', 'label' => 'Rating']]]],
        ]);

        $this->assertStringContainsString('class="hero hero-fullbleed"', $html);
        $this->assertStringContainsString('url(&quot;https://example.com/hero.jpg&quot;)', $html);
        $this->assertStringContainsString('class="menu-list"', $html);
        $this->assertStringContainsString('<span class="menu-item-price">$14</span>', $html);
        $this->assertStringContainsString('class="gallery-mosaic"', $html);
        $this->assertStringContainsString('<div class="steps-num">02</div>', $html);
        $this->assertStringContainsString('4.9★', $html, 'statistics saved as items must show');
    }

    public function test_split_hero_shows_text_beside_the_photo(): void
    {
        $html = $this->compileSections([
            ['id' => 'h', 'component' => 'hero', 'variant' => 'split_reverse', 'props' => [
                'headline' => 'Side by side', 'image' => ['src' => 'https://example.com/side.jpg'],
            ]],
        ]);

        $this->assertStringContainsString('hero-split reverse', $html);
        $this->assertStringContainsString('<div class="hero-split-image"><img src="https://example.com/side.jpg"', $html);
    }

    public function test_theme_radius_and_heading_case_reach_the_stylesheet_safely(): void
    {
        $doc = DefaultDocumentFactory::createDefault('Theme Test');
        $doc['site']['theme']['spacing']['borderRadius'] = ['small' => '0px', 'medium' => '2px', 'large' => '} body { display:none'];
        $doc['site']['theme']['typography']['headingCase'] = 'upper';

        $files = app(WebsiteCompilerService::class)->compile($doc);
        $html = $files['assets/style.css'];

        $this->assertStringContainsString('--radius-md: 2px;', $html);
        $this->assertStringContainsString('--radius-lg: 1rem;', $html, 'unsafe value must fall back');
        $this->assertStringNotContainsString('display:none', $html);
        $this->assertStringContainsString('--heading-transform: uppercase;', $html);
    }
}
