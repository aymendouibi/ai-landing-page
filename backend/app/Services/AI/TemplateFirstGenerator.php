<?php

namespace App\Services\AI;

use App\Enums\TemplateStatus;
use App\Models\Template;
use App\Services\AI\Prompts\PromptHelper;
use App\Services\AI\Prompts\TemplateCopyPrompt;
use App\Services\AI\Prompts\TemplateTranslatePrompt;
use App\Services\AI\Prompts\TemplateSelectionPrompt;
use App\Services\Documents\DocumentValidator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Generates a website by starting from the best-matching curated template and
 * rewriting only its copy. The template's layout, theme and imagery are kept,
 * so every generated site starts from a design that was made by a designer.
 */
class TemplateFirstGenerator
{
    protected const RTL_LANGUAGES = ['ar', 'he', 'fa', 'ur'];

    protected const MAX_CATALOG = 80;

    public function __construct(
        protected OpenRouterClient $client,
        protected ModelSelector $modelSelector,
        protected DocumentValidator $validator,
        protected TemplateCopyExtractor $extractor,
        protected AiWebsiteGenerator $fallback
    ) {}

    /**
     * @return array{document: array<string, mixed>, tokens_used: int, model_used: string, template_id: string|null, business_analysis: array<string, mixed>}
     */
    public function generate(
        string $userPrompt,
        ?string $style = null,
        ?string $language = null,
        ?callable $progressCallback = null,
        bool $includePremium = false
    ): array {
        @set_time_limit(180);
        $report = fn (int $p) => $progressCallback ? $progressCallback($p, '') : null;

        $templates = $this->catalogTemplates($includePremium);
        if ($templates->isEmpty()) {
            return $this->fallback->generate($userPrompt, null, $progressCallback) + ['template_id' => null];
        }

        $model = $this->modelSelector->getModelForTask('document_generation');
        $catalog = $this->describeCatalog($templates);

        // 1. Pick a template and name the business.
        $report(20);
        $selectionResponse = $this->client->chatCompletion(
            messages: TemplateSelectionPrompt::build($userPrompt, array_values($catalog), $style, $language),
            preferredModel: $model,
            jsonMode: true
        );
        $tokens = ($selectionResponse['tokens_input'] ?? 0) + ($selectionResponse['tokens_output'] ?? 0);
        $selection = $this->safeJson($selectionResponse['content'] ?? '');

        $template = $templates->get($selection['template'] ?? '')
            ?? $this->bestKeywordMatch($templates, $catalog, $userPrompt, $style);

        $businessName = $this->cleanName($selection['business_name'] ?? null) ?? 'My Business';
        $industry = trim((string) ($selection['industry'] ?? '')) ?: ($template->industry ?? 'Business');
        $languageCode = $this->languageCode($selection['language_code'] ?? null);

        // 2. Rewrite the template's copy for this business.
        $report(45);
        $document = $template->activeVersion->document;
        $entries = $this->extractor->extract($document);

        $copyResponse = $this->client->chatCompletion(
            messages: TemplateCopyPrompt::build($userPrompt, $businessName, $industry, $template->name, $language, $entries),
            preferredModel: $model,
            jsonMode: true,
            accept: fn (string $content) => $this->isCompleteCopy($this->copyTexts($content), $entries)
        );
        $tokens += ($copyResponse['tokens_input'] ?? 0) + ($copyResponse['tokens_output'] ?? 0);
        $texts = $this->copyTexts($copyResponse['content'] ?? '');

        if (!$this->isCompleteCopy($texts, $entries)) {
            throw new \RuntimeException('The AI returned incomplete website copy. Please try again.');
        }

        // 3. Assemble.
        $report(85);
        $document = $this->extractor->apply($document, $entries, $texts);
        $document = $this->extractor->neutralizeExternalLinks($document);
        $document = $this->extractor->replaceContactDetails($document, $userPrompt);
        $document = $this->finalize($document, $businessName, $languageCode);

        $this->validator->validate($document);
        $template->incrementUseCount();
        $report(100);

        return [
            'document' => $document,
            'tokens_used' => $tokens,
            'model_used' => $copyResponse['model_used'] ?? $model,
            'template_id' => $template->id,
            'business_analysis' => [
                'business_name' => $businessName,
                'industry' => $industry,
                'template' => $template->slug,
            ],
        ];
    }

    /** Languages the app offers for a new site, by ISO 639-1 code. */
    public const LANGUAGES = [
        'en' => 'English', 'fr' => 'French', 'es' => 'Spanish', 'de' => 'German',
        'pt' => 'Portuguese', 'it' => 'Italian', 'nl' => 'Dutch', 'ar' => 'Arabic',
        'tr' => 'Turkish', 'ru' => 'Russian', 'pl' => 'Polish', 'ja' => 'Japanese',
        'zh' => 'Chinese (Simplified)', 'ko' => 'Korean', 'hi' => 'Hindi', 'id' => 'Indonesian',
    ];

    /**
     * Sets the site's language and translates the template's text into it.
     * Throws when the AI can't translate; the caller keeps the original text.
     *
     * @param array<string, mixed> $document
     * @return array<string, mixed>
     */
    public function translate(array $document, string $languageCode, string $businessName): array
    {
        $document = $this->withLanguage($document, $languageCode);
        $language = self::LANGUAGES[$languageCode] ?? null;
        if ($language === null || $languageCode === 'en') {
            return $document;
        }

        // A site made from a template keeps its testimonials, so they are
        // translated too.
        $entries = $this->extractor->extract($document, includeHidden: true);
        if ($entries === []) {
            return $document;
        }

        $response = $this->client->chatCompletion(
            messages: TemplateTranslatePrompt::build($language, $businessName, $entries),
            preferredModel: $this->modelSelector->getModelForTask('document_generation'),
            jsonMode: true,
            accept: fn (string $content) => $this->isCompleteCopy($this->copyTexts($content), $entries)
        );
        $texts = $this->copyTexts($response['content'] ?? '');
        if (!$this->isCompleteCopy($texts, $entries)) {
            throw new \RuntimeException('The AI returned an incomplete translation.');
        }

        return $this->extractor->apply($document, $entries, $texts);
    }

    /**
     * @param array<string, mixed> $document
     * @return array<string, mixed>
     */
    public function withLanguage(array $document, string $languageCode): array
    {
        $languageCode = $this->languageCode($languageCode);
        $document['site']['settings'] = array_merge($document['site']['settings'] ?? [], [
            'language' => $languageCode,
            'direction' => in_array($languageCode, self::RTL_LANGUAGES, true) ? 'rtl' : 'ltr',
        ]);

        return $document;
    }

    /**
     * @return array<string, mixed>
     */
    protected function copyTexts(string $content): array
    {
        $copy = $this->safeJson($content);

        return is_array($copy['texts'] ?? null) ? $copy['texts'] : $copy;
    }

    /**
     * Leaving most of the template's original words in place would show another
     * business's copy, so a mostly-empty answer counts as a failure.
     *
     * @param array<string, mixed> $texts
     * @param array<int, mixed> $entries
     */
    protected function isCompleteCopy(array $texts, array $entries): bool
    {
        $answered = count(array_filter(
            array_keys($entries),
            fn (int $i) => is_string($texts['c' . $i] ?? null) && trim($texts['c' . $i]) !== ''
        ));

        return $entries === [] || $answered >= count($entries) * 0.6;
    }

    /**
     * @return Collection<string, Template> keyed "t1", "t2", ...
     */
    protected function catalogTemplates(bool $includePremium): Collection
    {
        return Template::query()
            ->with(['activeVersion', 'category'])
            ->where('status', TemplateStatus::Published)
            ->where('is_public', true)
            ->whereHas('activeVersion')
            ->when(!$includePremium, fn ($q) => $q->where('is_premium', false))
            ->orderByDesc('is_featured')
            ->orderByDesc('use_count')
            ->limit(self::MAX_CATALOG)
            ->get()
            ->filter(fn (Template $t) => !empty($t->activeVersion?->document['pages'][0]['sections'] ?? null))
            ->values()
            ->keyBy(fn (Template $t, int $i) => 't' . ($i + 1));
    }

    /**
     * @param Collection<string, Template> $templates
     * @return array<string, array<string, mixed>>
     */
    protected function describeCatalog(Collection $templates): array
    {
        $catalog = [];
        foreach ($templates as $key => $template) {
            $doc = $template->activeVersion->document;
            $sections = collect($doc['pages'][0]['sections'] ?? [])->pluck('component')->filter()->unique()->values()->all();

            $catalog[$key] = [
                'key' => $key,
                'name' => $template->name,
                'industry' => $template->industry,
                'category' => $template->category?->name,
                'description' => mb_substr((string) $template->description, 0, 160),
                'mood' => $this->isDark($doc) ? 'dark' : 'light',
                'heading_font' => $doc['site']['theme']['typography']['headingFamily'] ?? null,
                'sections' => $sections,
            ];
        }

        return $catalog;
    }

    /**
     * Used when the AI names a template that does not exist.
     *
     * @param Collection<string, Template> $templates
     * @param array<string, array<string, mixed>> $catalog
     */
    protected function bestKeywordMatch(Collection $templates, array $catalog, string $prompt, ?string $style): Template
    {
        $words = collect(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($prompt)))
            ->filter(fn ($w) => mb_strlen($w) > 3)
            ->unique();

        $best = null;
        $bestScore = -1;
        foreach ($catalog as $key => $entry) {
            $haystack = mb_strtolower(implode(' ', array_filter([
                $entry['name'], $entry['industry'], $entry['category'], $entry['description'],
            ])));
            $score = $words->filter(fn ($w) => str_contains($haystack, $w))->count() * 3;
            if ($style === 'bold' && $entry['mood'] === 'dark') {
                $score += 1;
            }
            if (in_array($style, ['clean', 'soft'], true) && $entry['mood'] === 'light') {
                $score += 1;
            }
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $key;
            }
        }

        return $templates->get($best) ?? $templates->first();
    }

    /**
     * @param array<string, mixed> $document
     * @return array<string, mixed>
     */
    protected function finalize(array $document, string $businessName, string $languageCode): array
    {
        $document['site']['name'] = $businessName;
        $document['site']['settings'] = array_merge($document['site']['settings'] ?? [], [
            'language' => $languageCode,
            'direction' => in_array($languageCode, self::RTL_LANGUAGES, true) ? 'rtl' : 'ltr',
        ]);

        if (isset($document['navigation']['logo']) && is_array($document['navigation']['logo'])) {
            $document['navigation']['logo']['text'] = $businessName;
        }

        foreach (($document['pages'] ?? []) as $p => $page) {
            foreach (($page['sections'] ?? []) as $s => $section) {
                if (in_array($section['component'] ?? null, TemplateCopyExtractor::HIDDEN_COMPONENTS, true)) {
                    // Hidden, not deleted: the owner can show it again from Layers once they have real reviews.
                    $document['pages'][$p]['sections'][$s]['visible'] = false;
                }
            }
        }

        return $document;
    }

    /**
     * @param array<string, mixed> $document
     */
    protected function isDark(array $document): bool
    {
        $hex = ltrim((string) ($document['site']['theme']['colors']['background'] ?? '#ffffff'), '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        if (!preg_match('/^[0-9a-f]{6}/i', $hex)) {
            return false;
        }
        [$r, $g, $b] = [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];

        return (0.2126 * $r + 0.7152 * $g + 0.0722 * $b) / 255 < 0.4;
    }

    /**
     * @return array<string, mixed>
     */
    protected function safeJson(string $content): array
    {
        try {
            return PromptHelper::extractJson($content);
        } catch (Throwable $e) {
            Log::warning('TemplateFirstGenerator: unparseable AI response', ['error' => $e->getMessage()]);

            return [];
        }
    }

    protected function cleanName(mixed $name): ?string
    {
        if (!is_string($name)) {
            return null;
        }
        $name = trim(strip_tags($name));

        return $name === '' ? null : mb_substr($name, 0, 80);
    }

    protected function languageCode(mixed $code): string
    {
        $code = is_string($code) ? strtolower(trim($code)) : '';

        return preg_match('/^[a-z]{2}$/', $code) === 1 ? $code : 'en';
    }
}
