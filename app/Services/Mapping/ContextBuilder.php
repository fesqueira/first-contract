<?php

namespace App\Services\Mapping;

use App\Services\Docx\Alignment\Alignment;
use App\Services\Docx\Alignment\AlignmentStatus;
use App\Services\Docx\Fields\FieldSet;

/**
 * Builds the words around a value in the first document: the article heading, the column header and
 * row label of its table cell, the paragraph before it when the value is a whole paragraph, and the
 * paragraph text between it and the neighbouring values.
 */
final class ContextBuilder
{
    /** @var array<int, list<array{0: int, 1: int}>> row => spans of detected values in the first document */
    private array $spans = [];

    /** @var array<string, int> "story:table:row:cell" => row index */
    private array $cells = [];

    public function __construct(private readonly Alignment $alignment, FieldSet $fields)
    {
        foreach ($fields->fields as $field) {
            foreach ($field->occurrences as $occurrence) {
                $location = $occurrence->locations[0];
                $this->spans[$occurrence->row][] = [$location->start, $location->end];
            }
        }
        foreach ($alignment->rows as $i => $row) {
            $cell = $row->paragraphs[0]?->cell;
            if ($cell) {
                $this->cells[$row->story->value.':'.$cell->table.':'.$cell->row.':'.$cell->cell] ??= $i;
            }
        }
    }

    public function at(int $rowIndex, int $start, int $end): ValueContext
    {
        $row = $this->alignment->rows[$rowIndex];
        $paragraph = $row->paragraphs[0];
        $text = $paragraph->text;

        $before = [$row->heading ?? ''];
        $cell = $paragraph->cell;
        if ($cell) {
            $key = $row->story->value.':'.$cell->table.':';
            if ($cell->row > 0) {
                $before[] = $this->labelText($this->cells[$key.'0:'.$cell->cell] ?? null);
            }
            if ($cell->cell > 0) {
                $before[] = $this->labelText($this->cells[$key.$cell->row.':0'] ?? null);
            }
        } elseif (trim(mb_substr($text, 0, $start)) === '' && trim(mb_substr($text, $end)) === '') {
            $previous = $this->alignment->rows[$rowIndex - 1] ?? null;
            if ($previous && $previous->story === $row->story) {
                $before[] = $previous->paragraphs[0]?->text ?? '';
            }
        }

        $from = 0;
        $to = mb_strlen($text);
        foreach ($this->spans[$rowIndex] ?? [] as [$s, $e]) {
            if ($e <= $start) {
                $from = max($from, $e);
            } elseif ($s >= $end) {
                $to = min($to, $s);
            }
        }
        $before[] = mb_substr($text, $from, $start - $from);

        return new ValueContext(
            trim(implode(' ', array_filter($before, fn (string $part) => trim($part) !== ''))),
            mb_substr($text, $start, $end - $start),
            trim(mb_substr($text, $end, $to - $end)),
        );
    }

    /** Where a table paragraph sits ("table cell, column CONTRACTOR:"), or null outside tables. */
    public function tablePosition(int $rowIndex): ?string
    {
        $row = $this->alignment->rows[$rowIndex];
        $cell = $row->paragraphs[0]?->cell;
        if (! $cell) {
            return null;
        }
        $key = $row->story->value.':'.$cell->table.':';
        $column = $cell->row > 0 ? $this->labelText($this->cells[$key.'0:'.$cell->cell] ?? null) : '';
        $label = $cell->cell > 0 ? $this->labelText($this->cells[$key.$cell->row.':0'] ?? null) : '';

        return 'table cell'.($column !== '' ? ', column '.$column : '').($label !== '' ? ', row '.$label : '');
    }

    /** The row's first-document text with detected values replaced by their field id. */
    public function marked(int $rowIndex, FieldSet $fields): string
    {
        $text = $this->alignment->rows[$rowIndex]->paragraphs[0]?->text ?? '';
        $marks = [];
        foreach ($fields->fields as $field) {
            foreach ($field->occurrences as $occurrence) {
                if ($occurrence->row === $rowIndex) {
                    $marks[] = [$occurrence->locations[0]->start, $occurrence->locations[0]->end, $field->id];
                }
            }
        }
        usort($marks, fn (array $a, array $b) => $b[0] <=> $a[0]);
        foreach ($marks as [$start, $end, $id]) {
            $text = mb_substr($text, 0, $start).'⟦'.$id.'⟧'.mb_substr($text, $end);
        }

        return $text;
    }

    /**
     * The text of a header or label cell. Only constant text counts, and not a cell that is itself
     * "Label: value" (the other party's line in a signature table).
     */
    private function labelText(?int $rowIndex): string
    {
        $row = $rowIndex === null ? null : $this->alignment->rows[$rowIndex];
        if ($row === null || $row->status !== AlignmentStatus::Identical) {
            return '';
        }
        $text = trim($row->paragraphs[0]->text);

        return preg_match('/:\s*\S/u', $text) ? '' : $text;
    }
}
