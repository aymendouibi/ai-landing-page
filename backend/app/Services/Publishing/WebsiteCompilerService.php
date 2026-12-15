<?php

namespace App\Services\Publishing;

use App\Services\Documents\DocumentValidator;
use Exception;

class WebsiteCompilerService
{
    public function __construct(
        protected DocumentValidator $validator
    ) {}

    /**
     * Compile a website document into a self-contained static site bundle.
     *
     * @param array $document
     * @param string|null $websiteId
     * @param string|null $canonicalUrl
     * @return array<string, string> File path => content
     * @throws Exception
     */
    public function compile(array $document, ?string $websiteId = null, ?string $canonicalUrl = null): array
    {
        // 1. Ensure valid document schema
        $this->validator->validate($document);

        $site = $document['site'] ?? [];
        $siteName = htmlspecialchars($site['name'] ?? 'Website', ENT_QUOTES, 'UTF-8');
        $theme = $site['theme'] ?? [];
        $page = $document['pages'][0] ?? []; // Home page
        $sections = $page['sections'] ?? [];
        $seo = $page['seo'] ?? [];

        $title = htmlspecialchars(!empty($seo['title']) ? $seo['title'] : "{$siteName}", ENT_QUOTES, 'UTF-8');
        $description = htmlspecialchars(!empty($seo['description']) ? $seo['description'] : "Welcome to {$siteName}", ENT_QUOTES, 'UTF-8');
        // Load the theme's own fonts too: templates set headingFamily /
        // bodyFamily, and settings.googleFonts is often just ['Inter'].
        $googleFonts = array_values(array_unique(array_filter(array_map(
            fn ($f) => is_string($f) ? trim($f) : '',
            array_merge(
                $site['settings']['googleFonts'] ?? [],
                [$theme['typography']['headingFamily'] ?? null, $theme['typography']['bodyFamily'] ?? null]
            )
        ))));
        if ($googleFonts === []) {
            $googleFonts = ['Inter'];
        }
        $siteStyle = $theme['style'] ?? [];
        $cardStyle = in_array($siteStyle['cards'] ?? null, ['shadow', 'outline', 'flat', 'none'], true) ? $siteStyle['cards'] : 'shadow';
        $alignStyle = ($siteStyle['align'] ?? null) === 'left' ? 'left' : 'center';
        $bodyClass = "cards-{$cardStyle} align-{$alignStyle}";

        // Build CSS
        $css = $this->compileCss($theme);

        // Build JS
        $js = $this->compileJs($websiteId);

        // Build Sections HTML
        $sectionsHtml = '';
        foreach ($sections as $section) {
            if (isset($section['visible']) && !$section['visible']) {
                continue;
            }
            $sectionsHtml .= $this->renderSection($section, $siteName, $websiteId);
        }

        $htmlLang = preg_match('/^[a-z]{2}$/', (string) ($site['settings']['language'] ?? '')) ? $site['settings']['language'] : 'en';
        $htmlDir = ($site['settings']['direction'] ?? 'ltr') === 'rtl' ? 'rtl' : 'ltr';

        // Build Navigation HTML
        $navHtml = $this->renderNavigation($document['navigation'] ?? [], $siteName);

        // Build Font Links
        $fontLinks = '';
        if (!empty($googleFonts)) {
            $families = implode('&family=', array_map(fn($f) => urlencode($f) . ':wght@400;500;600;700', $googleFonts));
            $fontLinks = '<link rel="preconnect" href="https://fonts.googleapis.com">' . "\n"
                . '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>' . "\n"
                . '<link href="https://fonts.googleapis.com/css2?family=' . $families . '&display=swap" rel="stylesheet">';
        }

        $canonicalTag = $canonicalUrl ? '<link rel="canonical" href="' . htmlspecialchars($canonicalUrl, ENT_QUOTES, 'UTF-8') . '">' : '';

        $favicon = $site['favicon'] ?? null;
        $faviconTag = '';
        if (!empty($favicon)) {
            $faviconEscaped = htmlspecialchars($favicon, ENT_QUOTES, 'UTF-8');
            $faviconTag = "<link rel=\"icon\" href=\"{$faviconEscaped}\">\n    <link rel=\"apple-touch-icon\" href=\"{$faviconEscaped}\">";
        }

        // Complete HTML
        $indexHtml = <<<HTML
<!DOCTYPE html>
<html lang="{$htmlLang}" dir="{$htmlDir}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{$title}</title>
    <meta name="description" content="{$description}">
    {$canonicalTag}
    {$faviconTag}
    <meta property="og:title" content="{$title}">
    <meta property="og:description" content="{$description}">
    <meta property="og:type" content="website">
    <meta name="twitter:card" content="summary_large_image">
    {$fontLinks}
    <link rel="stylesheet" href="assets/style.css">
</head>
<body class="{$bodyClass}">
    {$navHtml}
    <main>
        {$sectionsHtml}
    </main>
    <script src="assets/main.js"></script>
</body>
</html>
HTML;

        $notFoundHtml = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Page Not Found | {$siteName}</title>
    <link rel="stylesheet" href="assets/style.css">
    <style>
        .error-wrapper { display: flex; flex-direction: column; align-items: center; justify-content: center; min-height: 80vh; text-align: center; padding: 2rem; }
        .error-code { font-size: 6rem; font-weight: 800; color: var(--primary); margin: 0; }
        .error-msg { font-size: 1.5rem; margin: 1rem 0 2rem; color: var(--text-secondary); }
    </style>
</head>
<body>
    <div class="error-wrapper">
        <h1 class="error-code">404</h1>
        <p class="error-msg">The page or website you are looking for is currently unavailable or has been moved.</p>
        <a href="/" class="btn-primary">Return Home</a>
    </div>
</body>
</html>
HTML;

        return [
            'index.html' => $indexHtml,
            '404.html' => $notFoundHtml,
            'assets/style.css' => $css,
            'assets/main.js' => $js,
        ];
    }

    /**
     * Generate CSS styling with CSS variables derived from design tokens.
     */
    protected function compileCss(array $theme): string
    {
        $colors = $theme['colors'] ?? [];
        $primary = $colors['primary'] ?? '#2563EB';
        $secondary = $colors['secondary'] ?? '#7C3AED';
        $accent = $colors['accent'] ?? '#F59E0B';
        $background = $colors['background'] ?? '#FFFFFF';
        $surface = $colors['surface'] ?? '#F8FAFC';
        
        $textPrimary = is_array($colors['text'] ?? null) ? ($colors['text']['primary'] ?? '#0F172A') : ($colors['text'] ?? '#0F172A');
        $textSecondary = is_array($colors['text'] ?? null) ? ($colors['text']['secondary'] ?? '#475569') : '#475569';
        $textInverse = is_array($colors['text'] ?? null) ? ($colors['text']['inverse'] ?? '#FFFFFF') : '#FFFFFF';

        $headingFont = $theme['typography']['headingFamily'] ?? 'Inter, sans-serif';
        $bodyFont = $theme['typography']['bodyFamily'] ?? 'Inter, sans-serif';
        $maxWidth = $theme['spacing']['containerMaxWidth'] ?? '1200px';
        $radius = $theme['spacing']['borderRadius'] ?? [];
        $radiusSm = $this->cssValue($radius['small'] ?? null, '0.375rem');
        $radiusMd = $this->cssValue($radius['medium'] ?? null, '0.75rem');
        $radiusLg = $this->cssValue($radius['large'] ?? null, '1rem');
        $upper = ($theme['typography']['headingCase'] ?? null) === 'upper';
        $headingTransform = $upper ? 'uppercase' : 'none';
        $headingTracking = $upper ? '0.02em' : 'normal';

        return <<<CSS
:root {
    --primary: {$primary};
    --secondary: {$secondary};
    --accent: {$accent};
    --bg: {$background};
    --surface: {$surface};
    --text-primary: {$textPrimary};
    --text-secondary: {$textSecondary};
    --text-inverse: {$textInverse};
    --font-heading: '{$headingFont}', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
    --font-body: '{$bodyFont}', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
    --container-max: {$maxWidth};
    --radius-sm: {$radiusSm};
    --radius-md: {$radiusMd};
    --radius-lg: {$radiusLg};
    --heading-transform: {$headingTransform};
    --heading-tracking: {$headingTracking};
    --shadow-sm: 0 1px 2px 0 rgb(0 0 0 / 0.05);
    --shadow-md: 0 4px 6px -1px rgb(0 0 0 / 0.1), 0 2px 4px -2px rgb(0 0 0 / 0.1);
    --shadow-lg: 0 10px 15px -3px rgb(0 0 0 / 0.1), 0 4px 6px -4px rgb(0 0 0 / 0.1);
}

* { box-sizing: border-box; margin: 0; padding: 0; }
body {
    background-color: var(--bg);
    color: var(--text-primary);
    font-family: var(--font-body);
    line-height: 1.6;
    -webkit-font-smoothing: antialiased;
}

h1, h2, h3, h4, h5, h6 {
    font-family: var(--font-heading);
    color: var(--text-primary);
    line-height: 1.2;
    font-weight: 700;
    white-space: pre-line;
    text-transform: var(--heading-transform);
    letter-spacing: var(--heading-tracking);
}

a { color: inherit; text-decoration: none; }
img { max-width: 100%; height: auto; display: block; }

.container {
    width: 100%;
    max-width: var(--container-max);
    margin-left: auto;
    margin-right: auto;
    padding-left: 1.5rem;
    padding-right: 1.5rem;
}

.section {
    padding-top: 5rem;
    padding-bottom: 5rem;
}

.section.surface { background-color: var(--surface); }
.section.default { background-color: var(--bg); }
.section.dark { background-color: #0f172a; color: #f8fafc; }
.section.dark h1, .section.dark h2, .section.dark h3 { color: #f8fafc; }
.section.dark p, .section.dark li { color: #94a3b8; }
.section.dark .feature-card, .section.dark .product-card, .section.dark .stat-card { background: #1e293b; border-color: #334155; }
.section.brand { background-color: var(--primary); color: #ffffff; }
.section.brand h1, .section.brand h2, .section.brand h3 { color: #ffffff; }
.section.brand p, .section.brand li { color: rgba(255, 255, 255, 0.88); }
.section.brand .feature-card, .section.brand .product-card, .section.brand .stat-card { background: rgba(255, 255, 255, 0.12); border-color: rgba(255, 255, 255, 0.22); }
.section.brand .stat-value { color: #ffffff; }
.section.brand .btn-primary { background: #ffffff; color: var(--primary); }

/* Buttons */
.btn-primary {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background-color: var(--primary);
    color: var(--text-inverse);
    font-weight: 600;
    padding: 0.85rem 1.75rem;
    border-radius: var(--radius-md);
    transition: opacity 0.2s ease, transform 0.1s ease;
    border: none;
    cursor: pointer;
}
.btn-primary:hover { opacity: 0.92; transform: translateY(-1px); }

.btn-secondary {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background-color: transparent;
    color: var(--primary);
    border: 2px solid var(--primary);
    font-weight: 600;
    padding: 0.75rem 1.65rem;
    border-radius: var(--radius-md);
    transition: background-color 0.2s ease, color 0.2s ease;
    cursor: pointer;
}
.btn-secondary:hover { background-color: var(--primary); color: var(--text-inverse); }

/* Navigation */
.navbar {
    position: sticky;
    top: 0;
    z-index: 50;
    background-color: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(8px);
    border-bottom: 1px solid rgba(0, 0, 0, 0.05);
    padding: 1rem 0;
}
.nav-inner { display: flex; align-items: center; justify-content: space-between; }
.nav-logo { font-size: 1.35rem; font-weight: 700; color: var(--text-primary); }
.nav-links { display: flex; gap: 2rem; align-items: center; }
.nav-link { font-weight: 500; color: var(--text-secondary); transition: color 0.15s; }
.nav-link:hover { color: var(--primary); }
.nav-logo { font-family: var(--font-heading, inherit); color: var(--primary); }
.nav-minimal { background-color: var(--bg); border-bottom: none; backdrop-filter: none; }
.nav-minimal .nav-logo, .nav-centered .nav-logo { color: var(--text-primary); }
.nav-centered .nav-inner { flex-direction: column; gap: 0.6rem; }
.nav-centered .nav-logo { text-transform: uppercase; letter-spacing: 0.08em; }
.nav-brand { background-color: var(--primary); border-bottom: none; backdrop-filter: none; }
.nav-dark { background-color: #111318; border-bottom: none; backdrop-filter: none; }
.nav-brand .nav-logo, .nav-brand .nav-link, .nav-dark .nav-logo { color: var(--text-inverse, #fff); }
.nav-dark .nav-link { color: rgba(255, 255, 255, 0.78); }
.nav-brand .nav-link:hover, .nav-dark .nav-link:hover { color: #fff; opacity: 0.85; }
.nav-brand .btn-primary, .nav-dark .btn-primary { background-color: #fff; color: #111318; border-color: #fff; }
.nav-brand .btn-primary { color: var(--primary); }

/* Hero */
.hero { text-align: center; padding: 6rem 0; }
.hero h1 { font-size: 3.5rem; margin-bottom: 1.5rem; letter-spacing: -0.02em; }
.hero p { font-size: 1.25rem; color: var(--text-secondary); max-width: 650px; margin: 0 auto 2.5rem; }
.hero-actions { display: flex; gap: 1rem; justify-content: center; }

/* Features */
.features-header { text-align: center; margin-bottom: 3.5rem; }
.features-header h2 { font-size: 2.25rem; margin-bottom: 1rem; }
.features-header p { color: var(--text-secondary); font-size: 1.15rem; }
.features-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 2rem; }
.feature-card {
    background: var(--surface);
    padding: 2.5rem;
    border-radius: var(--radius-lg);
    box-shadow: var(--shadow-sm);
    border: 1px solid rgba(0, 0, 0, 0.04);
}
.feature-card h3 { font-size: 1.35rem; margin-bottom: 0.75rem; }
.feature-card p { color: var(--text-secondary); font-size: 0.975rem; }

/* Call to Action */
.cta-box {
    background-color: var(--surface);
    border-radius: var(--radius-lg);
    padding: 4.5rem 2rem;
    text-align: center;
    border: 1px solid rgba(0, 0, 0, 0.05);
}
.cta-box h2 { font-size: 2.5rem; margin-bottom: 1rem; }
.cta-box p { color: var(--text-secondary); margin-bottom: 2rem; font-size: 1.15rem; }

/* Contact Form */
.contact-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 4rem; align-items: start; }
.contact-form { display: flex; flex-direction: column; gap: 1.25rem; }
.form-group { display: flex; flex-direction: column; gap: 0.5rem; }
.form-group label { font-size: 0.875rem; font-weight: 600; color: var(--text-primary); }
.form-input, .form-textarea {
    padding: 0.85rem 1rem;
    border: 1px solid rgba(0, 0, 0, 0.15);
    border-radius: var(--radius-md);
    font-family: inherit;
    font-size: 1rem;
    outline: none;
    transition: border-color 0.15s;
}
.form-input:focus, .form-textarea:focus { border-color: var(--primary); }
.form-status { padding: 1rem; border-radius: var(--radius-md); display: none; font-size: 0.95rem; }
.form-status.success { display: block; background: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0; }
.form-status.error { display: block; background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; }

/* Footer */
.footer { padding: 3rem 0; border-top: 1px solid rgba(0, 0, 0, 0.06); }
.footer-inner { display: flex; justify-content: space-between; align-items: center; }
.footer-copy { color: var(--text-secondary); font-size: 0.875rem; }
.footer-links { display: flex; gap: 1.5rem; }
.footer-links a { color: var(--text-secondary); font-size: 0.875rem; }
.footer-links a:hover { color: var(--primary); }

/* Responsive adjustments */
@media (max-width: 768px) {
    .hero h1 { font-size: 2.5rem; }
    .contact-grid { grid-template-columns: 1fr; gap: 2rem; }
    .about-grid { grid-template-columns: 1fr !important; }
    .footer-inner { flex-direction: column; gap: 1.5rem; text-align: center; }
}

/* Products & eCommerce */
.products-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 1.75rem; margin-top: 2rem; }
.product-card { background: var(--surface); padding: 1.5rem; border-radius: var(--radius-lg); border: 1px solid rgba(0, 0, 0, 0.05); box-shadow: var(--shadow-sm); }
.product-card h3 { font-size: 1.25rem; margin-bottom: 0.5rem; }
.product-card p { color: var(--text-secondary); font-size: 0.95rem; }

/* Image Section */
.image-section { padding: 2.5rem 0; }
.image-frame { width: 100%; border-radius: 16px; overflow: hidden; box-shadow: 0 4px 16px rgba(0, 0, 0, 0.06); }
.image-caption { margin-top: 0.75rem; text-align: center; font-size: 0.9rem; color: var(--text-secondary); }

/* About / Story */
.about-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 3rem; align-items: center; }

/* Text Section */
.text-section { padding: 4rem 0; }

/* Hero layouts (mirrors renderer Hero.tsx) */
.hero-split { text-align: left; }
.hero-split-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 3.5rem; align-items: center; }
.hero-split p { margin-left: 0; }
.hero-split .hero-actions { justify-content: flex-start; }
.hero-split-image img { width: 100%; max-height: 480px; object-fit: cover; border-radius: var(--radius-lg); box-shadow: var(--shadow-lg); }
.hero-split.reverse .hero-split-image { order: -1; }
.hero-minimal .container { max-width: 760px; }
.hero-fullbleed { position: relative; min-height: min(86vh, 760px); display: flex; align-items: flex-end; background-size: cover; background-position: center; text-align: left; padding: 0; }
.hero-fullbleed::before { content: ''; position: absolute; inset: 0; background: linear-gradient(180deg, rgba(0, 0, 0, 0.15) 0%, rgba(0, 0, 0, 0.5) 45%, rgba(0, 0, 0, 0.85) 100%); }
.hero-fullbleed > .container { position: relative; padding-top: 7rem; padding-bottom: 4.5rem; }
.hero-fullbleed h1, .hero-fullbleed p { color: #ffffff; }
.hero-fullbleed h1 { max-width: 820px; }
.hero-fullbleed p { opacity: 0.9; max-width: 560px; margin-left: 0; }
.hero-fullbleed .hero-actions { justify-content: flex-start; }
.hero-fullbleed .btn-secondary { color: #ffffff; border-color: rgba(255, 255, 255, 0.7); }

/* Price list (products variant "menu") */
.menu-list { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); column-gap: 4rem; row-gap: 1.75rem; max-width: 1000px; margin: 2rem auto 0; }
.menu-item-head { display: flex; align-items: baseline; gap: 0.75rem; }
.menu-item-head h3 { font-size: 1.15rem; }
.menu-item-dots { flex: 1; border-bottom: 2px dotted currentColor; opacity: 0.3; }
.menu-item-price { font-weight: 700; color: var(--primary); white-space: nowrap; }
.menu-item p { margin-top: 0.35rem; font-size: 0.95rem; color: var(--text-secondary); }

/* Gallery variant "mosaic" */
.gallery-mosaic { display: grid; grid-template-columns: repeat(3, 1fr); grid-auto-rows: 190px; gap: 0.75rem; margin-top: 1.5rem; }
.gallery-mosaic > :first-child { grid-column: span 2; grid-row: span 2; }
.gallery-mosaic img { width: 100%; height: 100%; object-fit: cover; border-radius: var(--radius-lg); }

/* Features variant "steps" */
.steps-list { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 2.5rem; }
.steps-item { border-top: 2px solid var(--primary); padding-top: 1.25rem; }
.steps-num { font-family: var(--font-heading); font-size: 2.75rem; font-weight: 700; line-height: 1; color: var(--primary); margin-bottom: 0.75rem; }
.steps-item h3 { font-size: 1.2rem; margin-bottom: 0.5rem; }
.steps-item p { color: var(--text-secondary); }
.section.brand .steps-num, .section.dark .steps-num { color: inherit; }

/* Statistics */
.stats-header { text-align: center; margin-bottom: 2.5rem; }
.stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1.5rem; }
/* Statistics variant "divided" */
.stats-divided { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); border-top: 1px solid color-mix(in srgb, currentColor 18%, transparent); }
.stats-divided-item { padding: 1.75rem 1.25rem 0.5rem; border-left: 1px solid color-mix(in srgb, currentColor 18%, transparent); }
.stats-divided-item:first-child { border-left: 0; }
.stats-divided-value { font-family: var(--font-heading); font-size: clamp(2.5rem, 6vw, 3.75rem); line-height: 1; margin-bottom: 0.6rem; color: var(--primary); }
.section.brand .stats-divided-value, .section.dark .stats-divided-value { color: inherit; }

/* Features variant "list" */
.feature-list { display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); column-gap: 3.5rem; max-width: 1000px; margin: 0 auto; }
.feature-list-row { display: flex; gap: 1.25rem; padding: 1.5rem 0; border-bottom: 1px solid color-mix(in srgb, currentColor 14%, transparent); }
.feature-list-icon { flex: none; width: 44px; height: 44px; border-radius: var(--radius-sm); display: flex; align-items: center; justify-content: center; color: var(--primary); background: color-mix(in srgb, var(--primary) 10%, transparent); }
.feature-list-row h3 { font-size: 1.15rem; margin-bottom: 0.35rem; }
.feature-list-row p { color: var(--text-secondary); }

/* CTA variant "split" */
.cta-split { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1.75rem 3rem; padding: clamp(2rem, 5vw, 3.5rem); border-radius: var(--radius-lg); background: var(--primary); color: var(--text-inverse); }
.cta-split > div { flex: 1 1 320px; }
.cta-split h2 { color: var(--text-inverse); margin-bottom: 0.75rem; }
.cta-split p { color: var(--text-inverse); opacity: 0.85; margin: 0; }
.cta-split .cta-split-btn { background: var(--text-inverse); color: var(--primary); }

/* Site card styles (theme.style.cards) */
.cards-outline .feature-card, .cards-outline .stat-card, .cards-outline .product-card { background: transparent; box-shadow: none; border: 1.5px solid color-mix(in srgb, var(--text-primary) 16%, transparent); }
.cards-flat .feature-card, .cards-flat .stat-card, .cards-flat .product-card { background: color-mix(in srgb, var(--primary) 7%, var(--bg)); box-shadow: none; border: 0; }
.cards-none .feature-card, .cards-none .stat-card { background: transparent; box-shadow: none; border: 0; border-top: 2px solid var(--primary); border-radius: 0; padding: 1.5rem 0 0; }
.cards-flat .cta-box { background: color-mix(in srgb, var(--primary) 7%, var(--bg)); border: 0; }

/* Site alignment (theme.style.align) */
.align-left .features-header, .align-left .stats-header, .align-left .cta-box { text-align: left; }
.align-left .features-header p { max-width: 640px; }

@media (max-width: 768px) {
    .hero-split-grid { grid-template-columns: 1fr; gap: 2rem; }
    .hero-split.reverse .hero-split-image { order: 0; }
    .gallery-mosaic { grid-template-columns: repeat(2, 1fr); grid-auto-rows: 140px; }
}
CSS;
    }

    /**
     * Generate standalone client-side JavaScript.
     */
    protected function compileJs(?string $websiteId): string
    {
        $idParam = $websiteId ? json_encode($websiteId) : 'null';

        return <<<JS
(function() {
    'use strict';
    
    // Smooth scroll for internal links
    document.querySelectorAll('a[href^="#"]').forEach(anchor => {
        anchor.addEventListener('click', function(e) {
            const targetId = this.getAttribute('href');
            if (targetId.length > 1) {
                const target = document.querySelector(targetId);
                if (target) {
                    e.preventDefault();
                    target.scrollIntoView({ behavior: 'smooth' });
                }
            }
        });
    });

    // Contact Form AJAX Handler
    const forms = document.querySelectorAll('.contact-form');
    forms.forEach(form => {
        form.addEventListener('submit', async function(e) {
            e.preventDefault();
            const formId = form.dataset.formId;
            const statusBox = form.querySelector('.form-status');
            const submitBtn = form.querySelector('button[type="submit"]');

            if (!formId) return;

            const formData = new FormData(form);
            const payload = {};
            formData.forEach((value, key) => { payload[key] = value; });

            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.dataset.originalText = submitBtn.innerText;
                submitBtn.innerText = 'Sending...';
            }

            try {
                const res = await fetch('/api/v1/forms/' + encodeURIComponent(formId) + '/submit', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                    body: JSON.stringify(payload)
                });

                if (res.ok) {
                    form.reset();
                    if (statusBox) {
                        statusBox.className = 'form-status success';
                        statusBox.innerText = 'Thank you! Your message has been sent successfully.';
                    }
                } else {
                    const err = await res.json().catch(() => ({}));
                    if (statusBox) {
                        statusBox.className = 'form-status error';
                        statusBox.innerText = err.message || 'Failed to submit form. Please try again.';
                    }
                }
            } catch (err) {
                if (statusBox) {
                    statusBox.className = 'form-status error';
                    statusBox.innerText = 'Network error. Please try again.';
                }
            } finally {
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.innerText = submitBtn.dataset.originalText || 'Send Message';
                }
            }
        });
    });
})();
JS;
    }

    protected function renderNavigation(array $navigation, string $siteName): string
    {
        $logoText = htmlspecialchars($navigation['logo']['text'] ?? $siteName, ENT_QUOTES, 'UTF-8');
        $logoSrc = !empty($navigation['logo']['src']) ? htmlspecialchars($navigation['logo']['src'], ENT_QUOTES, 'UTF-8') : null;

        $logoHtml = $logoSrc
            ? "<a href=\"/\" class=\"nav-logo\" style=\"display: inline-flex; align-items: center; gap: 0.5rem;\"><img src=\"{$logoSrc}\" alt=\"{$logoText}\" style=\"height: 2rem; max-height: 36px; width: auto; object-fit: contain;\"><span>{$logoText}</span></a>"
            : "<a href=\"/\" class=\"nav-logo\">{$logoText}</a>";

        $items = $navigation['items'] ?? [
            ['label' => 'Home', 'href' => '#', 'type' => 'link'],
            ['label' => 'Features', 'href' => '#features', 'type' => 'link'],
            ['label' => 'Contact', 'href' => '#contact', 'type' => 'button'],
        ];

        $linksHtml = '';
        foreach ($items as $item) {
            $label = htmlspecialchars($item['label'] ?? '', ENT_QUOTES, 'UTF-8');
            $href = htmlspecialchars($item['href'] ?? '#', ENT_QUOTES, 'UTF-8');
            $isBtn = ($item['type'] ?? '') === 'button';

            if ($isBtn) {
                $linksHtml .= "<a href=\"{$href}\" class=\"btn-primary\" style=\"padding: 0.5rem 1.25rem; font-size: 0.9rem;\">{$label}</a>";
            } else {
                $linksHtml .= "<a href=\"{$href}\" class=\"nav-link\">{$label}</a>";
            }
        }

        $style = $navigation['style'] ?? 'solid';
        $navClass = in_array($style, ['solid', 'transparent', 'minimal', 'centered', 'brand', 'dark'], true) ? $style : 'solid';

        return <<<HTML
<header class="navbar nav-{$navClass}">
    <div class="container nav-inner">
        {$logoHtml}
        <nav class="nav-links">
            {$linksHtml}
        </nav>
    </div>
</header>
HTML;
    }

    /**
     * Templates and AI output sometimes encode line breaks as <br> tags. All text is
     * escaped on output, so convert them to newlines; headings use white-space: pre-line.
     */
    /**
     * Feature icons are stored as lucide names ("shield-check", "Sparkles") or
     * as emoji. Names become the same inline SVG the editor shows; anything
     * else (emoji, short text) is printed as text.
     */
    /**
     * A theme value placed in the stylesheet: only plain CSS lengths pass,
     * so a document cannot break out of the <style> block.
     */
    protected function cssValue(mixed $value, string $fallback): string
    {
        return is_string($value) && preg_match('/^[0-9.]+(px|rem|em|%)?$/', trim($value)) ? trim($value) : $fallback;
    }

    protected function renderIcon(mixed $icon): string
    {
        static $svgs = null;
        $svgs ??= require resource_path('icons/lucide.php');

        $name = is_string($icon) ? trim($icon) : '';
        if ($name === '') {
            return $svgs['sparkles'];
        }

        if (preg_match('/^[A-Za-z][A-Za-z0-9-]*$/', $name)) {
            $key = strtolower(preg_replace(['/([a-z0-9])([A-Z])/', '/([A-Za-z])([0-9])/'], '$1-$2', $name));

            return $svgs[$key] ?? $svgs['sparkles'];
        }

        return htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
    }

    protected function normalizeLineBreaks(mixed $value): mixed
    {
        if (is_string($value)) {
            return preg_replace('/<br\s*\/?>/i', "\n", $value);
        }
        if (is_array($value)) {
            return array_map(fn ($v) => $this->normalizeLineBreaks($v), $value);
        }

        return $value;
    }

    protected function renderSection(array $section, string $siteName, ?string $websiteId): string
    {
        $id = htmlspecialchars($section['id'] ?? '', ENT_QUOTES, 'UTF-8');
        $component = $section['component'] ?? '';
        $props = $this->normalizeLineBreaks($section['props'] ?? []);
        $bgStyle = $section['styles']['background'] ?? 'default';

        switch ($component) {
            case 'hero':
                $headline = htmlspecialchars($props['headline'] ?? "Welcome to {$siteName}", ENT_QUOTES, 'UTF-8');
                $subheadline = htmlspecialchars($props['subheadline'] ?? '', ENT_QUOTES, 'UTF-8');
                $ctaText = htmlspecialchars($props['ctaText'] ?? 'Get Started', ENT_QUOTES, 'UTF-8');
                $ctaLink = htmlspecialchars($props['ctaLink'] ?? '#contact', ENT_QUOTES, 'UTF-8');
                $secCtaText = !empty($props['secondaryCtaText']) ? htmlspecialchars($props['secondaryCtaText'], ENT_QUOTES, 'UTF-8') : null;
                $secCtaLink = !empty($props['secondaryCtaLink']) ? htmlspecialchars($props['secondaryCtaLink'], ENT_QUOTES, 'UTF-8') : null;
                $badge = !empty($props['badge']) ? '<div class="hero-badge" style="display: inline-flex; align-items: center; gap: 0.5rem; padding: 0.35rem 0.85rem; border-radius: 9999px; background: rgba(99, 102, 241, 0.12); color: var(--primary); font-size: 0.8rem; font-weight: 700; letter-spacing: 0.05em; border: 1px solid rgba(99, 102, 241, 0.25); margin-bottom: 1.5rem;">' . htmlspecialchars($props['badge'], ENT_QUOTES, 'UTF-8') . '</div><br>' : '';
                $heroImg = is_array($props['image'] ?? null) && !empty($props['image']['src']) ? '<div class="hero-image-frame" style="margin-top: 3.5rem; max-width: 1000px; margin-left: auto; margin-right: auto; border-radius: 16px; overflow: hidden; box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.35); border: 1px solid rgba(255, 255, 255, 0.1);"><img src="' . htmlspecialchars($props['image']['src'], ENT_QUOTES, 'UTF-8') . '" alt="' . $headline . '" style="width: 100%; height: auto; display: block;" loading="lazy"></div>' : '';

                $actions = "<a href=\"{$ctaLink}\" class=\"btn-primary\">{$ctaText}</a>";
                if ($secCtaText && $secCtaLink) {
                    $actions .= " <a href=\"{$secCtaLink}\" class=\"btn-secondary\">{$secCtaText}</a>";
                }

                $variant = $section['variant'] ?? 'centered';
                $heroImage = $props['image'] ?? null;
                $heroSrc = is_array($heroImage) ? ($heroImage['src'] ?? $heroImage['url'] ?? '') : (is_string($heroImage) ? $heroImage : '');
                $heroAlt = is_array($heroImage) && !empty($heroImage['alt'])
                    ? htmlspecialchars((string) $heroImage['alt'], ENT_QUOTES, 'UTF-8')
                    : $headline;

                if ($variant === 'fullbleed' && $heroSrc !== '') {
                    // url() inside a style attribute: escape for HTML, and quote for CSS.
                    $bgUrl = htmlspecialchars(str_replace(['"', '\\'], ['%22', '%5C'], $heroSrc), ENT_QUOTES, 'UTF-8');

                    return <<<HTML
<section id="hero" class="hero hero-fullbleed" role="img" aria-label="{$heroAlt}" style="background-image: url(&quot;{$bgUrl}&quot;);">
    <div class="container">
        <h1>{$headline}</h1>
        <p>{$subheadline}</p>
        <div class="hero-actions">
            {$actions}
        </div>
    </div>
</section>
HTML;
                }

                if (in_array($variant, ['split_image', 'split_reverse'], true)) {
                    $reverse = $variant === 'split_reverse' ? ' reverse' : '';
                    $splitImg = $heroSrc !== ''
                        ? '<div class="hero-split-image"><img src="' . htmlspecialchars($heroSrc, ENT_QUOTES, 'UTF-8') . '" alt="' . $heroAlt . '"></div>'
                        : '';

                    return <<<HTML
<section id="hero" class="section hero hero-split{$reverse} {$bgStyle}">
    <div class="container">
        <div class="hero-split-grid">
            <div>
                {$badge}
                <h1>{$headline}</h1>
                <p>{$subheadline}</p>
                <div class="hero-actions">
                    {$actions}
                </div>
            </div>
            {$splitImg}
        </div>
    </div>
</section>
HTML;
                }

                $minimal = $variant === 'minimal' ? ' hero-minimal' : '';

                return <<<HTML
<section id="hero" class="section hero{$minimal} {$bgStyle}">
    <div class="container">
        {$badge}
        <h1>{$headline}</h1>
        <p>{$subheadline}</p>
        <div class="hero-actions">
            {$actions}
        </div>
        {$heroImg}
    </div>
</section>
HTML;

            case 'statistics':
                $title = htmlspecialchars($props['title'] ?? 'Our Impact in Numbers', ENT_QUOTES, 'UTF-8');
                $metrics = $props['metrics'] ?? $props['items'] ?? [];
                $metricsHtml = '';
                foreach ($metrics as $m) {
                    $val = htmlspecialchars($m['value'] ?? '', ENT_QUOTES, 'UTF-8');
                    $lbl = htmlspecialchars($m['label'] ?? '', ENT_QUOTES, 'UTF-8');
                    if (($section['variant'] ?? null) === 'divided') {
                        $metricsHtml .= "<div class=\"stats-divided-item\"><div class=\"stats-divided-value\">{$val}</div><p>{$lbl}</p></div>";

                        continue;
                    }
                    $metricsHtml .= <<<HTML
<div class="stat-card" style="text-align: center; padding: 2rem 1.5rem; background: var(--surface); border-radius: var(--radius-lg); border: 1px solid rgba(255, 255, 255, 0.05); box-shadow: var(--shadow-sm);">
    <div class="stat-value" style="font-size: 2.75rem; font-weight: 800; color: var(--primary); letter-spacing: -0.03em;">{$val}</div>
    <div style="margin-top: 0.5rem; font-size: 0.95rem; font-weight: 500; color: var(--text-secondary);">{$lbl}</div>
</div>
HTML;
                }
                $statsGridClass = ($section['variant'] ?? null) === 'divided' ? 'stats-divided' : 'stats-grid';

                return <<<HTML
<section id="metrics" class="section {$bgStyle}">
    <div class="container">
        <div class="stats-header">
            <h2>{$title}</h2>
        </div>
        <div class="{$statsGridClass}">
            {$metricsHtml}
        </div>
    </div>
</section>
HTML;

            case 'features':
                $title = htmlspecialchars($props['title'] ?? 'Features', ENT_QUOTES, 'UTF-8');
                $subtitle = htmlspecialchars($props['subtitle'] ?? '', ENT_QUOTES, 'UTF-8');
                $items = $props['items'] ?? [];

                $cards = '';
                $isSteps = ($section['variant'] ?? null) === 'steps';
                $isList = ($section['variant'] ?? null) === 'list';
                foreach ($items as $index => $item) {
                    $iTitle = htmlspecialchars($item['title'] ?? '', ENT_QUOTES, 'UTF-8');
                    if ($isSteps) {
                        $num = str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT);
                        $iDesc = htmlspecialchars($item['description'] ?? '', ENT_QUOTES, 'UTF-8');
                        $cards .= "<div class=\"steps-item\"><div class=\"steps-num\">{$num}</div><h3>{$iTitle}</h3><p>{$iDesc}</p></div>";

                        continue;
                    }
                    $iDesc = htmlspecialchars($item['description'] ?? '', ENT_QUOTES, 'UTF-8');
                    $icon = $this->renderIcon($item['icon'] ?? null);
                    if ($isList) {
                        $cards .= "<div class=\"feature-list-row\"><div class=\"feature-list-icon\">{$icon}</div><div><h3>{$iTitle}</h3><p>{$iDesc}</p></div></div>";

                        continue;
                    }
                    $cards .= <<<HTML
<div class="feature-card">
    <div class="feature-icon" style="width: 44px; height: 44px; border-radius: 10px; background: rgba(37, 99, 235, 0.1); color: var(--primary); display: inline-flex; align-items: center; justify-content: center; margin-bottom: 1rem; font-weight: 700; font-size: 0.85rem;">
        {$icon}
    </div>
    <h3>{$iTitle}</h3>
    <p>{$iDesc}</p>
</div>
HTML;
                }

                $featuresGridClass = $isSteps ? 'steps-list' : ($isList ? 'feature-list' : 'features-grid');

                return <<<HTML
<section id="features" class="section {$bgStyle}">
    <div class="container">
        <div class="features-header">
            <h2>{$title}</h2>
            <p>{$subtitle}</p>
        </div>
        <div class="{$featuresGridClass}">
            {$cards}
        </div>
    </div>
</section>
HTML;

            case 'cta':
                $headline = htmlspecialchars($props['headline'] ?? 'Ready to get started?', ENT_QUOTES, 'UTF-8');
                $desc = htmlspecialchars($props['description'] ?? '', ENT_QUOTES, 'UTF-8');
                $btnText = htmlspecialchars($props['buttonText'] ?? $props['ctaText'] ?? 'Get Started', ENT_QUOTES, 'UTF-8');
                $btnLink = htmlspecialchars($props['buttonLink'] ?? $props['ctaLink'] ?? '#contact', ENT_QUOTES, 'UTF-8');

                if (($section['variant'] ?? null) === 'split') {
                    return <<<HTML
<section class="section {$bgStyle}">
    <div class="container">
        <div class="cta-split">
            <div><h2>{$headline}</h2><p>{$desc}</p></div>
            <a href="{$btnLink}" class="btn-primary cta-split-btn">{$btnText}</a>
        </div>
    </div>
</section>
HTML;
                }

                return <<<HTML
<section class="section {$bgStyle}">
    <div class="container">
        <div class="cta-box">
            <h2>{$headline}</h2>
            <p>{$desc}</p>
            <a href="{$btnLink}" class="btn-primary">{$btnText}</a>
        </div>
    </div>
</section>
HTML;

            case 'contact':
                $title = htmlspecialchars($props['title'] ?? 'Contact Us', ENT_QUOTES, 'UTF-8');
                $desc = htmlspecialchars($props['description'] ?? 'Fill out the form below and we will get back to you shortly.', ENT_QUOTES, 'UTF-8');
                $formTarget = htmlspecialchars($websiteId ?? 'default', ENT_QUOTES, 'UTF-8');

                return <<<HTML
<section id="contact" class="section {$bgStyle}">
    <div class="container">
        <div class="contact-grid">
            <div>
                <h2>{$title}</h2>
                <p style="color: var(--text-secondary); margin-top: 1rem;">{$desc}</p>
            </div>
            <div>
                <form class="contact-form" data-form-id="{$formTarget}">
                    <div class="form-status"></div>
                    <div class="form-group">
                        <label for="name">Your Name</label>
                        <input type="text" id="name" name="name" class="form-input" required placeholder="Jane Doe">
                    </div>
                    <div class="form-group">
                        <label for="email">Email Address</label>
                        <input type="email" id="email" name="email" class="form-input" required placeholder="jane@example.com">
                    </div>
                    <div class="form-group">
                        <label for="message">Message</label>
                        <textarea id="message" name="message" class="form-textarea" rows="4" required placeholder="How can we help?"></textarea>
                    </div>
                    <button type="submit" class="btn-primary">Send Message</button>
                </form>
            </div>
        </div>
    </div>
</section>
HTML;

            case 'image':
                $imgSrc = htmlspecialchars($props['url'] ?? $props['src'] ?? $props['imageUrl'] ?? $props['image'] ?? 'https://images.unsplash.com/photo-1554118811-1e0d58224f24?auto=format&fit=crop&w=1200&q=80', ENT_QUOTES, 'UTF-8');
                $alt = htmlspecialchars($props['alt'] ?? 'Website visual', ENT_QUOTES, 'UTF-8');
                $isFit = ($props['fit'] ?? 'crop') === 'fit';
                $objFit = $isFit ? 'contain' : 'cover';
                $maxH = $isFit ? '420px' : '340px';
                $caption = !empty($props['caption']) ? '<p class="image-caption">' . htmlspecialchars($props['caption'], ENT_QUOTES, 'UTF-8') . '</p>' : '';

                return <<<HTML
<section class="section image-section {$bgStyle}">
    <div class="container">
        <div class="image-frame">
            <img src="{$imgSrc}" alt="{$alt}" style="width: 100%; max-height: {$maxH}; object-fit: {$objFit}; display: block;" loading="lazy">
        </div>
        {$caption}
    </div>
</section>
HTML;

            case 'products':
                $title = htmlspecialchars($props['headline'] ?? $props['title'] ?? 'Our Products', ENT_QUOTES, 'UTF-8');
                $subtitle = htmlspecialchars($props['subheadline'] ?? $props['subtitle'] ?? $props['description'] ?? '', ENT_QUOTES, 'UTF-8');
                $items = $props['items'] ?? [
                    ['name' => 'Signature Blend', 'price' => '$18.00', 'description' => 'Rich, balanced with notes of chocolate and roasted hazelnut.'],
                    ['name' => 'Single Origin Ethiopia', 'price' => '$22.00', 'description' => 'Bright and floral with delicate jasmine and citrus finish.'],
                    ['name' => 'Cold Brew Reserve', 'price' => '$16.00', 'description' => 'Steeped for 18 hours. Smooth, naturally sweet and bold.'],
                ];

                $itemsHtml = '';
                $isMenu = ($section['variant'] ?? null) === 'menu';
                foreach ($items as $item) {
                    $iName = htmlspecialchars($item['name'] ?? $item['title'] ?? '', ENT_QUOTES, 'UTF-8');
                    $iPrice = htmlspecialchars($item['price'] ?? '', ENT_QUOTES, 'UTF-8');
                    $iDesc = htmlspecialchars($item['description'] ?? '', ENT_QUOTES, 'UTF-8');
                    if ($isMenu) {
                        $priceHtml = $iPrice !== '' ? "<span class=\"menu-item-price\">{$iPrice}</span>" : '';
                        $descHtml = $iDesc !== '' ? "<p>{$iDesc}</p>" : '';
                        $itemsHtml .= "<div class=\"menu-item\"><div class=\"menu-item-head\"><h3>{$iName}</h3><span class=\"menu-item-dots\"></span>{$priceHtml}</div>{$descHtml}</div>";

                        continue;
                    }
                    $iImg = !empty($item['image']) ? '<img src="' . htmlspecialchars($item['image'], ENT_QUOTES, 'UTF-8') . '" alt="' . $iName . '" style="width: 100%; height: 160px; object-fit: cover; border-radius: 8px;">' : '';
                    $itemsHtml .= <<<HTML
<div class="product-card">
    {$iImg}
    <div style="display: flex; justify-content: space-between; align-items: baseline; margin-top: 0.75rem;">
        <h3>{$iName}</h3>
        <span style="font-weight: 700; color: var(--primary);">{$iPrice}</span>
    </div>
    <p style="margin-top: 0.5rem; color: var(--text-secondary);">{$iDesc}</p>
</div>
HTML;
                }

                $productsGridClass = $isMenu ? 'menu-list' : 'products-grid';

                return <<<HTML
<section id="products" class="section {$bgStyle}">
    <div class="container">
        <div style="text-align: center; margin-bottom: 2rem;">
            <h2>{$title}</h2>
            <p style="color: var(--text-secondary); margin-top: 0.5rem;">{$subtitle}</p>
        </div>
        <div class="{$productsGridClass}">
            {$itemsHtml}
        </div>
    </div>
</section>
HTML;

            case 'story':
            case 'about':
                $title = htmlspecialchars($props['headline'] ?? $props['title'] ?? 'Our Story', ENT_QUOTES, 'UTF-8');
                $body = htmlspecialchars($props['subheadline'] ?? $props['body'] ?? $props['content'] ?? $props['description'] ?? '', ENT_QUOTES, 'UTF-8');
                // The editor and renderer store the image as {src, alt}; older
                // documents may hold a plain URL string.
                $image = $props['image'] ?? null;
                $imgSrc = is_array($image) ? ($image['src'] ?? '') : (is_string($image) ? $image : '');
                $imgAlt = is_array($image) && !empty($image['alt'])
                    ? htmlspecialchars((string) $image['alt'], ENT_QUOTES, 'UTF-8')
                    : $title;
                $img = $imgSrc !== '' ? '<div class="about-image"><img src="' . htmlspecialchars($imgSrc, ENT_QUOTES, 'UTF-8') . '" alt="' . $imgAlt . '" style="width: 100%; border-radius: 12px; object-fit: cover;" loading="lazy"></div>' : '';
                $highlights = '';
                foreach ((array) ($props['highlights'] ?? []) as $highlight) {
                    if (is_string($highlight) && trim($highlight) !== '') {
                        $highlights .= '<li style="margin-top: 0.5rem;">' . htmlspecialchars($highlight, ENT_QUOTES, 'UTF-8') . '</li>';
                    }
                }
                if ($highlights !== '') {
                    $highlights = '<ul style="margin-top: 1.25rem; padding-left: 1.25rem; color: var(--text-secondary);">' . $highlights . '</ul>';
                }

                // The editor shows the photo on the left unless the variant says right.
                $imageRight = ($section['variant'] ?? null) === 'image_right';
                $imgBefore = $imageRight ? '' : $img;
                $imgAfter = $imageRight ? $img : '';

                return <<<HTML
<section id="about" class="section about-section {$bgStyle}">
    <div class="container">
        <div class="about-grid">
            {$imgBefore}
            <div class="about-content">
                <h2>{$title}</h2>
                <p style="margin-top: 1rem; line-height: 1.7; color: var(--text-secondary);">{$body}</p>
                {$highlights}
            </div>
            {$imgAfter}
        </div>
    </div>
</section>
HTML;

            case 'gallery':
                $title = htmlspecialchars($props['title'] ?? 'Gallery', ENT_QUOTES, 'UTF-8');
                // The editor saves photos in `items` ({src, caption, alt}); `images`
                // ({url, alt}) is the older shape.
                $images = $props['items'] ?? $props['images'] ?? [
                    ['url' => 'https://images.unsplash.com/photo-1554118811-1e0d58224f24?auto=format&fit=crop&w=600&q=80', 'alt' => 'Gallery photo 1'],
                    ['url' => 'https://images.unsplash.com/photo-1514432324607-a09d9b4aefdd?auto=format&fit=crop&w=600&q=80', 'alt' => 'Gallery photo 2'],
                    ['url' => 'https://images.unsplash.com/photo-1495474472287-4d71bcdd2085?auto=format&fit=crop&w=600&q=80', 'alt' => 'Gallery photo 3'],
                ];
                $galleryHtml = '';
                $isMosaic = ($section['variant'] ?? null) === 'mosaic';
                foreach ($images as $gImg) {
                    $gUrl = htmlspecialchars($gImg['url'] ?? $gImg['src'] ?? '', ENT_QUOTES, 'UTF-8');
                    $gAlt = htmlspecialchars($gImg['alt'] ?? 'Gallery image', ENT_QUOTES, 'UTF-8');
                    $galleryHtml .= $isMosaic
                        ? "<div class=\"gallery-item\"><img src=\"{$gUrl}\" alt=\"{$gAlt}\" loading=\"lazy\"></div>"
                        : "<div class=\"gallery-item\"><img src=\"{$gUrl}\" alt=\"{$gAlt}\" style=\"width: 100%; height: 200px; object-fit: cover; border-radius: 10px;\" loading=\"lazy\"></div>";
                }

                $galleryGridAttr = $isMosaic
                    ? 'class="gallery-mosaic"'
                    : 'style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; margin-top: 1.5rem;"';

                return <<<HTML
<section id="gallery" class="section {$bgStyle}">
    <div class="container">
        <h2>{$title}</h2>
        <div {$galleryGridAttr}>
            {$galleryHtml}
        </div>
    </div>
</section>
HTML;

            case 'text':
                $headline = !empty($props['headline']) ? '<h2>' . htmlspecialchars($props['headline'], ENT_QUOTES, 'UTF-8') . '</h2>' : '';
                $content = htmlspecialchars($props['content'] ?? $props['body'] ?? $props['text'] ?? '', ENT_QUOTES, 'UTF-8');

                return <<<HTML
<section class="section text-section {$bgStyle}">
    <div class="container" style="max-width: 720px; line-height: 1.8;">
        {$headline}
        <div class="text-body" style="margin-top: 1rem; color: var(--text-secondary); font-size: 1.1rem;">
            <p>{$content}</p>
        </div>
    </div>
</section>
HTML;

            case 'visit':
                $title = htmlspecialchars($props['title'] ?? 'Visit Us', ENT_QUOTES, 'UTF-8');
                // Only what the owner filled in: never a made-up address or number.
                $rows = '';
                foreach (['address' => 'Address', 'hours' => 'Hours', 'phone' => 'Phone', 'email' => 'Email'] as $field => $label) {
                    $value = trim((string) ($props[$field] ?? ''));
                    if ($value === '') {
                        continue;
                    }
                    $spacing = $rows === '' ? '' : ' style="margin-top: 0.5rem;"';
                    $rows .= "<p{$spacing}><strong>{$label}:</strong> " . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '</p>';
                }
                $card = $rows === '' ? '' : '<div class="visit-card" style="margin-top: 1.5rem; padding: 1.5rem; background: var(--surface); border-radius: 14px; border: 1px solid rgba(0, 0, 0, 0.08);">' . $rows . '</div>';

                return <<<HTML
<section id="visit" class="section visit-section {$bgStyle}">
    <div class="container">
        <h2>{$title}</h2>
        {$card}
    </div>
</section>
HTML;

            case 'testimonials':
            case 'reviews':
                $title = htmlspecialchars($props['title'] ?? 'What Our Customers Say', ENT_QUOTES, 'UTF-8');
                $items = $props['items'] ?? [];
                $cards = '';
                foreach ($items as $item) {
                    $quote = htmlspecialchars($item['quote'] ?? $item['content'] ?? '', ENT_QUOTES, 'UTF-8');
                    $author = htmlspecialchars($item['author'] ?? $item['name'] ?? 'Customer', ENT_QUOTES, 'UTF-8');
                    $role = !empty($item['role']) ? '<span style="font-size: 0.85rem; color: var(--text-secondary); display: block; margin-top: 0.2rem;">' . htmlspecialchars($item['role'], ENT_QUOTES, 'UTF-8') . '</span>' : '';
                    $avatar = !empty($item['avatar']) ? '<img src="' . htmlspecialchars($item['avatar'], ENT_QUOTES, 'UTF-8') . '" alt="' . $author . '" style="width: 42px; height: 42px; border-radius: 50%; object-fit: cover; margin-right: 12px;">' : '';
                    $ratingStars = !empty($item['rating']) ? '<div style="color: #F59E0B; margin-bottom: 0.75rem; letter-spacing: 2px;">' . str_repeat('★', (int)$item['rating']) . '</div>' : '';

                    $cards .= <<<HTML
<div class="testimonial-card" style="padding: 1.5rem; background: var(--surface); border-radius: 12px; border: 1px solid rgba(0, 0, 0, 0.06); display: flex; flex-direction: column; justify-content: space-between;">
    <div>
        {$ratingStars}
        <p style="font-style: italic; color: var(--text-secondary); line-height: 1.6;">"{$quote}"</p>
    </div>
    <div style="display: flex; align-items: center; margin-top: 1.25rem;">
        {$avatar}
        <div>
            <div style="font-weight: 600; color: var(--primary);">{$author}</div>
            {$role}
        </div>
    </div>
</div>
HTML;
                }
                return <<<HTML
<section class="section {$bgStyle}">
    <div class="container">
        <h2>{$title}</h2>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 1.5rem; margin-top: 1.5rem;">
            {$cards}
        </div>
    </div>
</section>
HTML;

            case 'footer':
                $copy = htmlspecialchars($props['copyright'] ?? "© " . date('Y') . " {$siteName}. All rights reserved.", ENT_QUOTES, 'UTF-8');
                $links = $props['links'] ?? [];

                $linksHtml = '';
                foreach ($links as $link) {
                    $lbl = htmlspecialchars($link['label'] ?? '', ENT_QUOTES, 'UTF-8');
                    $href = htmlspecialchars($link['href'] ?? '#', ENT_QUOTES, 'UTF-8');
                    $linksHtml .= "<a href=\"{$href}\">{$lbl}</a>";
                }

                return <<<HTML
<footer class="footer {$bgStyle}">
    <div class="container footer-inner">
        <div class="footer-copy">{$copy}</div>
        <div class="footer-links">{$linksHtml}</div>
    </div>
</footer>
HTML;

            default:
                return '';
        }
    }
}

