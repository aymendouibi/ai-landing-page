<?php

namespace App\Services\AI\Prompts;

class TemplateSelectionPrompt
{
    /**
     * @param array<int, array<string, mixed>> $catalog
     * @return array<array{role: string, content: string}>
     */
    public static function build(string $userPrompt, array $catalog, ?string $style, ?string $language): array
    {
        $styleHint = match ($style) {
            'bold' => 'The user asked for a BOLD look: prefer dark or high-contrast, confident designs.',
            'soft' => 'The user asked for a SOFT look: prefer light, warm, gentle designs.',
            'clean' => 'The user asked for a CLEAN look: prefer light, minimal, airy designs.',
            default => 'No visual style preference was given.',
        };
        $languageHint = $language ? "Target language for the website: {$language}." : 'Write in the language the business description is written in.';

        $system = <<<PROMPT
You are a senior web designer. You choose the best starting design for a small business website from a fixed catalog of professionally designed templates.
Pick the template whose industry, imagery and mood fit the business best. Industry fit matters most, then the requested visual style.
You MUST output pure, valid JSON only.
PROMPT;

        $catalogJson = json_encode($catalog, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $user = <<<PROMPT
Business description from the user:
"{$userPrompt}"

{$styleHint}
{$languageHint}

Template catalog:
{$catalogJson}

Respond with JSON exactly like:
{
  "template": "the key of the chosen template, e.g. t3",
  "business_name": "the brand name (use the one the user gave; otherwise invent a short fitting one)",
  "industry": "short industry label for this business, e.g. Bakery, Yoga studio, Accounting firm",
  "language_code": "ISO 639-1 code of the target language, e.g. en, fr, ar"
}
PROMPT;

        return [
            ['role' => 'system', 'content' => $system],
            ['role' => 'user', 'content' => $user],
        ];
    }
}
