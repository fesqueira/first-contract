<?php

namespace App\Services\Templates;

use App\Services\Formats\InputParser;

/**
 * "Saved as your standard" (T26): after a contract is made, the template keeps the wording Renee chose,
 * the clauses she flagged for revision (until they are marked as reviewed), and the last value decided
 * for each deviation. A decision is kept for reference only: the next contract decides again (D9).
 */
final class TemplateStandard
{
    public function __construct(
        private readonly TemplateRepository $templates,
        private readonly InputParser $parser = new InputParser,
    ) {}

    /**
     * @param  array<int|string, int>|null  $wording  chosen variant by row; null keeps the saved choices
     * @param  list<int>|null  $flags  rows flagged for revision; null keeps the saved flags
     * @param  array<string, string>  $decisions  the value confirmed for each deviation, by field id
     * @return array<string, mixed>|null the template as saved, or null when it does not exist
     */
    public function save(string $id, ?array $wording, ?array $flags, array $decisions = []): ?array
    {
        $data = $this->templates->raw($id);
        $template = $this->templates->find($id);
        if ($data === null || $template === null) {
            return null;
        }

        $variants = [];
        foreach ($template->wording as $difference) {
            $variants[$difference->row] = count($difference->variants);
        }
        if ($wording !== null) {
            $data['wording_choices'] = (object) array_filter(
                array_map('intval', $wording),
                fn (int $choice, $row) => isset($variants[$row]) && $choice >= 0 && $choice < $variants[$row],
                ARRAY_FILTER_USE_BOTH,
            );
        }
        if ($flags !== null) {
            $data['counsel_flags'] = array_values(array_unique(array_filter(array_map('intval', $flags), fn (int $row) => isset($variants[$row]))));
        }
        $saved = (array) ($data['decisions'] ?? []);
        foreach ($template->deviations as $deviation) {
            $field = $template->fields->field($deviation->field);
            $value = isset($decisions[$deviation->field]) && $field ? $this->parser->parse($field->kind, $decisions[$deviation->field]) : null;
            if ($value !== null) {
                $saved[$deviation->field] = ['kind' => $value->kind->value, 'value' => $value->value];
            }
        }
        $data['decisions'] = (object) $saved;
        $data['updated_at'] = now()->toIso8601String();
        $this->templates->save($data);

        return $this->templates->raw($id);
    }
}
