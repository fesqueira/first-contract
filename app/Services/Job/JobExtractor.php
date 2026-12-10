<?php

namespace App\Services\Job;

use App\Services\Formats\InputParser;
use App\Services\Formats\ValueKind;
use App\Services\Mapping\AiUnavailable;
use App\Services\Mapping\OpenAiClient;
use App\Services\Templates\StoredTemplate;

/**
 * Reads Renee's notes about the job into the form (D5: the AI only extracts). Every value the AI returns
 * is checked against the notes: a value written there word for word is kept as hers; a value made from
 * words of the notes (a title for the scope) is kept as a suggestion she must check; anything else is
 * dropped. A date, amount or percentage must also be readable.
 */
final class JobExtractor
{
    private const INSTRUCTIONS = <<<'TXT'
        You copy the details of a new subcontract from a contractor's notes into the fields of a form.
        - Copy each value exactly as the notes write it. Never invent, complete or correct a value.
        - Dates, amounts and percentages too: copy "July 13, 2026" as "July 13, 2026", never as "2026-07-13"; "$638,000" as "$638,000".
        - If the notes do not give a value for a field, return null for it.
        - For each value, "quote" is the exact words of the notes it comes from, copied character for character.
        - Only "Scope Name" may be a short title you make from the scope in the notes (for example "Concrete Work"); its quote is the scope words.
        - A person's name and their title are separate fields ("Luis Ferreira, Owner": name "Luis Ferreira", title "Owner").
        - The subcontractor is the company being hired; the general contractor (the company writing the notes) is not a field here.
        TXT;

    public function __construct(
        private readonly OpenAiClient $ai,
        private readonly JobForm $form,
        private readonly InputParser $parser = new InputParser,
    ) {}

    public function available(): bool
    {
        return $this->ai->configured();
    }

    /**
     * @return array<string, JobValue> by field id
     *
     * @throws AiUnavailable when there is no AI or it fails: Renee types the values
     */
    public function extract(StoredTemplate $template, string $notes): array
    {
        $fields = [];
        foreach ($this->form->of($template)['groups'] as $group) {
            foreach ($group['fields'] as $field) {
                $fields[$field['id']] = $field;
            }
        }

        $answer = $this->ai->json([
            ['role' => 'system', 'content' => self::INSTRUCTIONS],
            ['role' => 'user', 'content' => json_encode([
                'fields' => array_values(array_map(fn (array $f) => ['field' => $f['id'], 'label' => $f['label'], 'type' => $f['kind']], $fields)),
                'notes' => $notes,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)],
        ], 'job_values', $this->schema(array_keys($fields)));

        $values = [];
        foreach ($answer['values'] ?? [] as $item) {
            $field = $fields[$item['field'] ?? ''] ?? null;
            if ($field === null || ! is_string($item['value'] ?? null) || trim($item['value']) === '') {
                continue;
            }
            if (($value = $this->verify($field, trim($item['value']), (string) ($item['quote'] ?? ''), $notes)) !== null) {
                $values[$field['id']] = $value;
            }
        }

        return $values;
    }

    /** @param  array<string, mixed>  $field */
    private function verify(array $field, string $value, string $quote, string $notes): ?JobValue
    {
        $kind = ValueKind::from($field['kind']);
        if ($kind !== ValueKind::Text && $this->parser->parse($kind, $value) === null) {
            return null;
        }
        if ($this->contains($notes, $value)) {
            return new JobValue($field['id'], $value, JobValue::NOTES, $quote !== '' && $this->contains($notes, $quote) ? $quote : $value);
        }
        // A date, amount or percentage the AI wrote another way is kept only when the notes' own words say the same.
        if ($kind !== ValueKind::Text && $quote !== '' && $this->contains($notes, $quote)) {
            $own = $this->ownWords($quote);
            if ($own !== null && $this->parser->parse($kind, $own)?->equals($this->parser->parse($kind, $value))) {
                return new JobValue($field['id'], $own, JobValue::NOTES, $quote);
            }
        }
        if ($kind === ValueKind::Text && $field['code'] === 'scope_name' && $quote !== '' && $this->contains($notes, $quote)) {
            return new JobValue($field['id'], $value, JobValue::SUGGESTED, $quote);
        }

        return null;
    }

    /** "Start: July 13, 2026." → "July 13, 2026": the quote without its label and final punctuation. */
    private function ownWords(string $quote): ?string
    {
        $own = trim(preg_replace(['/^[^:]{1,40}:\s*/u', '/[.;,]+$/u'], '', trim($quote)));

        return $own === '' ? null : $own;
    }

    private function contains(string $notes, string $text): bool
    {
        $normal = fn (string $s) => mb_strtolower(trim(preg_replace('/\s+/u', ' ', $s)));

        return $normal($text) !== '' && str_contains($normal($notes), $normal($text));
    }

    /** @param  list<string>  $ids */
    private function schema(array $ids): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['values'],
            'properties' => [
                'values' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => ['field', 'value', 'quote'],
                        'properties' => [
                            'field' => ['type' => 'string', 'enum' => $ids],
                            'value' => ['type' => ['string', 'null']],
                            'quote' => ['type' => ['string', 'null']],
                        ],
                    ],
                ],
            ],
        ];
    }
}
