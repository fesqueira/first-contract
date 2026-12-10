<?php

namespace App\Services\Ready;

use App\Services\Formats\Fill;
use App\Services\Templates\StoredTemplate;

/**
 * The text this contract must have, paragraph by paragraph: the template's approved text (fields
 * written as {{F1}}) with each field replaced by the value written in that place, and each clause
 * Renee chose a wording for replaced by that wording, removed, or added after the paragraph that
 * precedes it. Empty paragraphs are left out.
 */
final class ApprovedText
{
    /**
     * @param  list<Fill>  $fills  every place a value is written, in reference-contract positions
     * @param  list<array<string, mixed>>  $clauseEdits  the clause edits of the fill plan
     * @return array<string, list<string>> expected paragraph texts, by part
     */
    public function of(StoredTemplate $template, array $fills, array $clauseEdits): array
    {
        $written = [];
        foreach ($fills as $fill) {
            $location = $fill->occurrence->locations[$template->base];
            $written[$location->part][$location->paragraph][] = [$location->start, $fill->text];
        }
        $clauses = [];
        $removed = [];
        $added = [];
        foreach ($clauseEdits as $edit) {
            match ($edit['kind']) {
                'clause_remove' => $removed[$edit['part']][$edit['paragraph']] = true,
                'clause_add' => $added[$edit['part']][] = $edit,
                default => $clauses[$edit['part']][$edit['paragraph']] = $edit['text'],
            };
        }

        // Each paragraph has a position; an added clause goes just after its anchor (or before the first one).
        $positioned = [];
        foreach ($template->text as $paragraph) {
            $part = $paragraph['part'];
            $index = $paragraph['paragraph'];
            if (isset($removed[$part][$index])) {
                continue;
            }
            if (isset($clauses[$part][$index])) {
                $positioned[$part][] = [$index, $clauses[$part][$index]];

                continue;
            }
            $values = $written[$part][$index] ?? [];
            usort($values, fn (array $a, array $b) => $a[0] <=> $b[0]);
            $i = 0;
            // Placeholders were written in reading order, so the n-th one is the n-th place in the paragraph.
            $positioned[$part][] = [$index, preg_replace_callback('/\{\{[A-Z]\d+\}\}/', function (array $m) use ($values, &$i) {
                return $values[$i++][1] ?? $m[0];
            }, $paragraph['text'])];
        }
        foreach ($added as $part => $edits) {
            foreach ($edits as $n => $edit) {
                $at = $edit['placement'] === 'before' ? $edit['paragraph'] - 0.5 : $edit['paragraph'] + 0.5;
                $positioned[$part][] = [$at + $n / 1000, $edit['text']];
            }
        }

        $expected = [];
        foreach ($positioned as $part => $paragraphs) {
            usort($paragraphs, fn (array $a, array $b) => $a[0] <=> $b[0]);
            $expected[$part] = array_column($paragraphs, 1);
        }

        return $expected;
    }
}
