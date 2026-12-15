<?php

namespace App\Services\AI\Prompts;

class TemplateCopyPrompt
{
    /**
     * @param array<int, array{where: string, text: string}> $entries
     * @return array<array{role: string, content: string}>
     */
    public static function build(
        string $userPrompt,
        string $businessName,
        string $industry,
        string $templateName,
        ?string $language,
        array $entries
    ): array {
        $items = [];
        foreach ($entries as $i => $entry) {
            $items['c' . $i] = ['where' => $entry['where'], 'text' => $entry['text']];
        }
        $itemsJson = json_encode($items, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $languageLine = $language ? "Write every text in {$language}." : 'Write every text in the language of the business description.';

        $system = <<<PROMPT
You are a direct-response copywriter adapting a professionally designed website template for a real small business.
The layout, images and colors stay as they are; you only replace the words.
Rules:
- Rewrite EVERY text so it is about the user's business. Nothing about the template's original business may remain.
- Keep each text close to the original's length (within about 30%) and the same role: a short button label stays a short button label, a heading stays a heading.
- If the original contains a <br> line break, keep one in a sensible place.
- Never invent awards, certifications, press mentions, customer names or reviews.
- Prices, phone numbers, emails and addresses: use what the user gave; otherwise use clear placeholders such as "€00", "+00 000 000 000", "hello@yourbusiness.com", "Your street, Your city".
- Numbers in statistics must be modest and believable, or replaced by non-numeric facts the user gave.
- {$languageLine}
You MUST output pure, valid JSON only.
PROMPT;

        $user = <<<PROMPT
Business description from the user:
"{$userPrompt}"
Business name: {$businessName}
Industry: {$industry}
Template being adapted: {$templateName}

Texts to rewrite ("where" tells you which part of the page each text belongs to):
{$itemsJson}

Respond with JSON exactly like:
{ "texts": { "c0": "new text", "c1": "new text" } }
Include every key.
PROMPT;

        return [
            ['role' => 'system', 'content' => $system],
            ['role' => 'user', 'content' => $user],
        ];
    }
}
