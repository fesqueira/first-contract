<?php

namespace App\Services\Templates;

use App\Services\Docx\Alignment\ComparisonText;
use App\Services\Mapping\KnownFields;
use App\Services\Wording\ClauseVariant;
use App\Services\Wording\WordingDifference;

/**
 * Carries Renee's standard over to a template analysed again: the wording chosen, the clauses flagged for
 * revision and the decisions. Rows and field ids may have moved, so clauses are found by their text and
 * fields by their values. A choice whose wording no longer exists is dropped, and asked again.
 */
final class StandardCarrier
{
    /** @return array{decisions: object, wording_choices: object, counsel_flags: list<int>} */
    public function carry(StoredTemplate $template, TemplateAnalysis $analysis, KnownFields $known): array
    {
        $choices = $flags = [];
        foreach ($template->wording as $before) {
            $now = $this->sameClause($before, $analysis->wording);
            if ($now === null) {
                continue;
            }
            $chosen = $before->variants[$template->wordingChoices[$before->row] ?? -1] ?? null;
            if ($chosen !== null) {
                $index = array_search($this->key($chosen), array_map($this->key(...), $now->variants), true);
                if ($index !== false) {
                    $choices[$now->row] = $index;
                }
            }
            if (in_array($before->row, $template->counselFlags, true)) {
                $flags[] = $now->row;
            }
        }

        $decisions = [];
        foreach ($analysis->fields->primaries() as $field) {
            $value = $template->decisions[$known->match($field->mapped->field, $field->mapped->kind)?->id() ?? ''] ?? null;
            if ($value !== null) {
                $decisions[$field->id()] = ['kind' => $value->kind->value, 'value' => $value->value];
            }
        }

        return ['decisions' => (object) $decisions, 'wording_choices' => (object) $choices, 'counsel_flags' => $flags];
    }

    /** @param  list<WordingDifference>  $differences */
    private function sameClause(WordingDifference $before, array $differences): ?WordingDifference
    {
        $texts = fn (WordingDifference $d) => array_map($this->key(...), array_filter($d->variants, fn (ClauseVariant $v) => $v->text !== null));
        foreach ($differences as $now) {
            if ($now->story === $before->story && array_intersect($texts($before), $texts($now)) !== []) {
                return $now;
            }
        }

        return null;
    }

    private function key(ClauseVariant $variant): string
    {
        return $variant->text === null ? "\0absent" : ComparisonText::of($variant->text);
    }
}
