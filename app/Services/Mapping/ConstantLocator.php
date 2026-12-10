<?php

namespace App\Services\Mapping;

use App\Services\Docx\Alignment\Alignment;
use App\Services\Docx\Fields\FieldOccurrence;
use App\Services\Docx\Fields\FieldSet;
use App\Services\Docx\Fields\ParagraphParts;
use App\Services\Docx\Fields\RunLocator;
use App\Services\Docx\Fields\ValueLocation;

/**
 * Finds every place a constant value is written, in every document: the check that a suggested
 * constant really exists in the files. Case is ignored (the capitals in the signature block count)
 * and text already taken by a detected field is skipped.
 */
final class ConstantLocator
{
    public function __construct(private readonly RunLocator $runs = new RunLocator) {}

    /**
     * @return array{value: string, occurrences: list<FieldOccurrence>}|null the value as written where it is not
     *                                                                       in capitals, and every place it appears;
     *                                                                       null when any document lacks it
     */
    public function locate(string $value, Alignment $alignment, FieldSet $fields, ParagraphParts $parts): ?array
    {
        $needle = mb_strtolower(trim($value));
        if ($needle === '') {
            return null;
        }
        $taken = $this->takenSpans($fields);

        $places = [];
        foreach ($alignment->rows as $index => $row) {
            if (in_array(null, $row->paragraphs, true)) {
                continue;
            }
            $found = array_map(fn ($paragraph, int $d) => $this->find($needle, $paragraph->text, $taken[$index][$d] ?? []), $row->paragraphs, array_keys($row->paragraphs));
            for ($k = 0; $k < min(array_map('count', $found)); $k++) {
                $locations = [];
                foreach ($row->paragraphs as $d => $paragraph) {
                    $start = $found[$d][$k];
                    $end = $start + mb_strlen($needle);
                    ['runs' => $runs, 'wholeRuns' => $whole] = $this->runs->locate($paragraph, $start, $end);
                    $locations[] = new ValueLocation(mb_substr($paragraph->text, $start, $end - $start), $parts->partOf($d, $paragraph), $paragraph->index, $start, $end, $runs, $whole);
                }
                $places[] = [$index, $row, $locations];
            }
        }
        if ($places === []) {
            return null;
        }

        $display = trim($value);
        foreach ($places as [, , $locations]) {
            if (! $this->isCapitals($locations[0]->text)) {
                $display = $locations[0]->text;
                break;
            }
        }

        return [
            'value' => $display,
            'occurrences' => array_map(fn (array $place) => new FieldOccurrence(
                $place[0], $place[1]->story, $place[1]->heading, $place[2],
                $place[2][0]->text !== $display && $this->isCapitals($place[2][0]->text),
            ), $places),
        ];
    }

    private function isCapitals(string $text): bool
    {
        return preg_match('/\p{L}/u', $text) === 1 && mb_strtoupper($text) === $text;
    }

    /**
     * @param  list<array{0: int, 1: int}>  $taken
     * @return list<int> start offsets of the value in the text, outside taken spans
     */
    private function find(string $needle, string $text, array $taken): array
    {
        $haystack = mb_strtolower($text);
        $starts = [];
        $offset = 0;
        while (($at = mb_strpos($haystack, $needle, $offset)) !== false) {
            $end = $at + mb_strlen($needle);
            $free = ! array_filter($taken, fn (array $span) => $at < $span[1] && $end > $span[0]);
            $neighbours = ($at > 0 ? mb_substr($text, $at - 1, 1) : '').mb_substr($text, $end, 1);
            $boundary = ! preg_match('/[\p{L}\p{N}]/u', $neighbours);
            if ($free && $boundary) {
                $starts[] = $at;
            }
            $offset = $at + 1;
        }

        return $starts;
    }

    /** @return array<int, array<int, list<array{0: int, 1: int}>>> row => document => spans */
    private function takenSpans(FieldSet $fields): array
    {
        $taken = [];
        foreach ($fields->fields as $field) {
            foreach ($field->occurrences as $occurrence) {
                foreach ($occurrence->locations as $d => $location) {
                    $taken[$occurrence->row][$d][] = [$location->start, $location->end];
                }
            }
        }

        return $taken;
    }
}
