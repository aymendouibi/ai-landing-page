<?php

namespace App\Services\AI;

/**
 * Pulls the human-readable copy out of a website document so it can be
 * rewritten by the AI without touching layout, theme, images or links,
 * and writes rewritten copy back into the same places.
 */
class TemplateCopyExtractor
{
    /**
     * Keys whose values are never copy (media, links, styling, identifiers).
     */
    protected const NON_COPY_KEY_PATTERN = '/(^|_)(id|src|href|url|link|icon|image|images|img|avatar|logo|video|variant|component|color|colour|background|bg|style|styles|type|platform|align|alignment|size|layout|order|visible|responsive|width|height|ratio|target|rel)$|(Link|Url|Src|Href|Icon|Color|Size|Id|Image)$/';

    /**
     * Components whose content would be fabricated if rewritten (reviews from
     * customers who do not exist). They are hidden instead of rewritten.
     */
    public const HIDDEN_COMPONENTS = ['testimonials'];

    /**
     * @param array<string, mixed> $document
     * @return array<int, array{path: array<int, string|int>, where: string, text: string}>
     */
    public function extract(array $document, bool $includeHidden = false): array
    {
        $entries = [];

        foreach (($document['navigation']['items'] ?? []) as $i => $item) {
            $this->addIfCopy($entries, ['navigation', 'items', $i, 'label'], 'navigation.menu_item', $item['label'] ?? null);
        }

        foreach (($document['pages'] ?? []) as $p => $page) {
            $this->addIfCopy($entries, ['pages', $p, 'title'], 'page.title', $page['title'] ?? null);
            $this->addIfCopy($entries, ['pages', $p, 'description'], 'page.description', $page['description'] ?? null);
            $this->addIfCopy($entries, ['pages', $p, 'seo', 'title'], 'seo.title', $page['seo']['title'] ?? null);
            $this->addIfCopy($entries, ['pages', $p, 'seo', 'description'], 'seo.description', $page['seo']['description'] ?? null);

            foreach (($page['sections'] ?? []) as $s => $section) {
                $component = (string) ($section['component'] ?? 'section');
                if (!$includeHidden && in_array($component, self::HIDDEN_COMPONENTS, true)) {
                    continue;
                }
                $this->walkProps(
                    $entries,
                    $section['props'] ?? [],
                    ['pages', $p, 'sections', $s, 'props'],
                    $component
                );
            }
        }

        return $entries;
    }

    /**
     * Write rewritten copy back. Entries without a usable replacement keep the
     * template's original text.
     *
     * @param array<string, mixed> $document
     * @param array<int, array{path: array<int, string|int>, where: string, text: string}> $entries
     * @param array<string, mixed> $replacements keyed "c{index}"
     * @return array<string, mixed>
     */
    public function apply(array $document, array $entries, array $replacements): array
    {
        foreach ($entries as $index => $entry) {
            $new = $replacements['c' . $index] ?? null;
            if (!is_string($new) || trim($new) === '') {
                continue;
            }
            $this->setPath($document, $entry['path'], trim($new));
        }

        return $document;
    }

    /**
     * Replace links that point at the template author's real-world pages
     * (booking sites, social profiles) with in-page anchors.
     *
     * @param array<string, mixed> $document
     * @return array<string, mixed>
     */
    public function neutralizeExternalLinks(array $document): array
    {
        $walk = function (&$node) use (&$walk) {
            if (!is_array($node)) {
                return;
            }
            foreach ($node as $key => &$value) {
                if (is_array($value)) {
                    $walk($value);
                    continue;
                }
                if (!is_string($key) || !is_string($value)) {
                    continue;
                }
                $isLinkKey = preg_match('/(^|_)(href|link|url)$|(Link|Url|Href)$/', $key) === 1;
                $isExternal = preg_match('#^(https?:)?//#i', $value) === 1 || preg_match('/^(mailto|tel):/i', $value) === 1;
                if ($isLinkKey && $isExternal && !$this->looksLikeImage($value)) {
                    $value = '#contact';
                }
            }
        };

        foreach (['navigation', 'pages'] as $root) {
            if (isset($document[$root])) {
                $walk($document[$root]);
            }
        }

        return $document;
    }

    /**
     * Swap the template business's phone number and email for the ones the
     * owner typed, or leave them empty (hidden on the page) for the owner to
     * fill in. A number has no letters, so it is never sent to the AI.
     *
     * @param array<string, mixed> $document
     * @return array<string, mixed>
     */
    public function replaceContactDetails(array $document, string $userPrompt): array
    {
        $email = preg_match('/[\p{L}\p{N}._%+-]+@[\p{L}\p{N}-]+(\.[\p{L}\p{N}-]+)+/u', $userPrompt, $m) ? $m[0] : '';
        $phone = $this->findPhone($userPrompt);

        $walk = function (array &$node) use (&$walk, $email, $phone) {
            foreach ($node as $key => &$value) {
                if (is_array($value)) {
                    $walk($value);
                } elseif (is_string($value) && in_array($key, ['phone', 'whatsapp'], true)) {
                    $value = $phone;
                } elseif (is_string($value) && $key === 'email') {
                    $value = $email;
                }
            }
        };

        foreach (['navigation', 'pages'] as $root) {
            if (isset($document[$root]) && is_array($document[$root])) {
                $walk($document[$root]);
            }
        }

        return $document;
    }

    protected function findPhone(string $text): string
    {
        preg_match_all('/(?<![\w+])[+(]?\d[\d ().-]{6,}\d(?!\w)/', $text, $matches);

        foreach ($matches[0] as $candidate) {
            $digits = strlen(preg_replace('/\D/', '', $candidate));
            // Short runs only count when they look dialled, so "2016 - 2020" is not a number.
            if ($digits <= 15 && ($digits >= 9 || ($digits === 8 && preg_match('/^[+(0]/', $candidate)))) {
                return $candidate;
            }
        }

        return '';
    }

    /**
     * @param array<int, array{path: array<int, string|int>, where: string, text: string}> $entries
     * @param array<int, string|int> $path
     */
    protected function walkProps(array &$entries, mixed $node, array $path, string $where): void
    {
        if (!is_array($node)) {
            return;
        }

        foreach ($node as $key => $value) {
            if (is_string($key) && preg_match(self::NON_COPY_KEY_PATTERN, $key) === 1 && $key !== 'alt') {
                // Image objects still carry alt text worth rewriting.
                if (is_array($value) && isset($value['alt'])) {
                    $this->addIfCopy($entries, [...$path, $key, 'alt'], "{$where}.{$key}.alt", $value['alt']);
                }
                continue;
            }

            $childWhere = is_int($key) ? $where : "{$where}.{$key}";
            $childPath = [...$path, $key];

            if (is_array($value)) {
                $this->walkProps($entries, $value, $childPath, $childWhere);
            } else {
                $this->addIfCopy($entries, $childPath, $childWhere, $value);
            }
        }
    }

    /**
     * @param array<int, array{path: array<int, string|int>, where: string, text: string}> $entries
     * @param array<int, string|int> $path
     */
    protected function addIfCopy(array &$entries, array $path, string $where, mixed $value): void
    {
        if (!is_string($value)) {
            return;
        }
        $text = trim($value);
        if ($text === '' || !preg_match('/\p{L}/u', $text)) {
            return;
        }
        if (preg_match('#^(https?:|//|/|\#|mailto:|tel:|data:)#i', $text) === 1) {
            return;
        }
        if (preg_match('/^#?[0-9a-f]{3,8}$/i', $text) === 1) {
            return;
        }

        $entries[] = ['path' => $path, 'where' => $where, 'text' => $text];
    }

    /**
     * @param array<string, mixed> $document
     * @param array<int, string|int> $path
     */
    protected function setPath(array &$document, array $path, string $value): void
    {
        $ref = &$document;
        foreach ($path as $segment) {
            if (!is_array($ref) || !array_key_exists($segment, $ref)) {
                return;
            }
            $ref = &$ref[$segment];
        }
        if (is_string($ref)) {
            $ref = $value;
        }
    }

    protected function looksLikeImage(string $url): bool
    {
        return preg_match('/\.(png|jpe?g|webp|gif|svg|avif)(\?|$)/i', $url) === 1
            || str_contains($url, 'images.unsplash.com');
    }
}
