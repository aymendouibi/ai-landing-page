<?php

namespace App\Services\AI\Prompts;

class TemplateTranslatePrompt
{
    /**
     * @param array<int, array{where: string, text: string}> $entries
     * @return array<array{role: string, content: string}>
     */
    public static function build(string $language, string $businessName, array $entries): array
    {
        $items = [];
        foreach ($entries as $i => $entry) {
            $items['c' . $i] = ['where' => $entry['where'], 'text' => $entry['text']];
        }
        $itemsJson = json_encode($items, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $system = <<<PROMPT
You translate the text of a website template into {$language}.
Rules:
- Translate EVERY text into natural, fluent {$language} that a local business would use. Do not add or remove information.
- Keep each text about the same length and the same role: a short button label stays a short button label.
- Keep the business name "{$businessName}", other brand names, prices, phone numbers, emails and addresses as they are.
- If the original contains a <br> line break, keep one in a sensible place.
You MUST output pure, valid JSON only.
PROMPT;

        $user = <<<PROMPT
Texts to translate ("where" tells you which part of the page each text belongs to):
{$itemsJson}

Respond with JSON exactly like:
{ "texts": { "c0": "translated text", "c1": "translated text" } }
Include every key.
PROMPT;

        return [
            ['role' => 'system', 'content' => $system],
            ['role' => 'user', 'content' => $user],
        ];
    }
}
