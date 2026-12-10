<?php

namespace App\Services\Wording;

use App\Services\Docx\Alignment\Alignment;
use App\Services\Docx\Alignment\AlignmentStatus;
use App\Services\Docx\Alignment\ComparisonText;
use App\Services\Formats\ContractRecency;
use App\Services\Formats\FormattedSet;
use App\Services\Formats\RecencyRank;
use App\Services\Mapping\FieldKind;

/**
 * T17: lists the clauses whose wording differs between the contracts, each wording verbatim with the
 * contracts that use it. The suggested standard is the wording of the most recent contract, even when
 * older contracts agree on another one: the most recent contract is the company's latest practice.
 *
 *  - Rows whose wording differs and rows found in only some contracts are listed.
 *  - Rows the mapper recognised as per-contract prose (the scope description) are not: they are values.
 *  - Spacing, curly quotes and clause numbers do not make a difference (the alignment ignores them).
 *  - Wording is never merged or rewritten: a variant is always one contract's paragraph as written.
 *  - When the most recent contract cannot be told (no dates, or two share the latest date and word the
 *    clause differently), nothing is suggested and the person chooses.
 */
final class WordingDetector
{
    public function __construct(private readonly ContractRecency $recency = new ContractRecency) {}

    /** @return list<WordingDifference> */
    public function detect(Alignment $alignment, FormattedSet $set): array
    {
        $prose = [];
        foreach ($set->fields as $field) {
            if ($field->mapped->kind === FieldKind::Prose) {
                foreach ($field->mapped->field->occurrences as $occurrence) {
                    $prose[$occurrence->row] = true;
                }
            }
        }

        $rank = $this->recency->rank($set);
        $order = $rank?->order ?? array_keys($alignment->documents);
        $dates = $rank?->dates ?? array_fill(0, count($alignment->documents), null);

        $differences = [];
        $last = [];
        foreach ($alignment->rows as $index => $row) {
            // Where a missing clause would go in each contract: after its paragraph of the nearest row above.
            $anchors = [];
            foreach (array_keys($alignment->documents) as $d) {
                $anchors[$d] = $row->paragraphs[$d] === null ? ($last[$row->story->value][$d] ?? -1) : null;
            }
            foreach ($row->paragraphs as $d => $paragraph) {
                if ($paragraph !== null) {
                    $last[$row->story->value][$d] = $paragraph->index;
                }
            }

            $kind = match ($row->status) {
                AlignmentStatus::WordingDiffers => WordingDifference::REWORDED,
                AlignmentStatus::OnlyInSome => WordingDifference::ADDED_OR_REMOVED,
                default => null,
            };
            if ($kind === null || isset($prose[$index])) {
                continue;
            }

            // Group the contracts by wording, visiting the most recent first.
            $groups = [];
            foreach ($order as $d) {
                $paragraph = $row->paragraphs[$d];
                $key = $paragraph === null ? "\0absent" : ComparisonText::of($paragraph->text);
                $groups[$key] ??= ['text' => $paragraph?->text, 'documents' => []];
                $groups[$key]['documents'][] = $d;
            }
            $variants = array_map(fn (array $g) => new ClauseVariant($g['text'], $g['documents']), array_values($groups));

            $differences[] = new WordingDifference($index, $row->story, $row->heading, $kind, $variants, $dates, $this->suggestion($rank, $variants), $kind === WordingDifference::ADDED_OR_REMOVED ? $anchors : []);
        }

        return $differences;
    }

    /** @param  list<ClauseVariant>  $variants */
    private function suggestion(?RecencyRank $rank, array $variants): ?int
    {
        if ($rank === null) {
            return null;
        }
        // Tied latest contracts that word the clause differently: no suggestion.
        if ($rank->tied && ! in_array($rank->order[1], $variants[0]->documents, true)) {
            return null;
        }

        return 0;
    }
}
