<?php

namespace App\Services\Templates;

use App\Services\Docx\Data\DocxDocument;
use App\Services\Formats\FormattedSet;

/**
 * The approved text of a template: every paragraph of the base contract (body, headers, footers), with
 * each field written as {{F1}}. It is what counsel approves and what the legal text of every new
 * contract is checked against.
 */
final class TemplateText
{
    /** @return list<array{part: string, paragraph: int, text: string}> */
    public function of(DocxDocument $base, int $baseIndex, FormattedSet $set): array
    {
        $marks = [];
        foreach ($set->fields as $field) {
            foreach ($field->slots as $slot) {
                $location = $slot->occurrence->locations[$baseIndex];
                $marks[$location->part][$location->paragraph][] = [$location->start, $location->end, $field->id()];
            }
        }

        $text = [];
        foreach ($base->stories as $story) {
            foreach ($story->paragraphs as $paragraph) {
                if (trim($paragraph->text) === '') {
                    continue;
                }
                $written = $paragraph->text;
                $spans = $marks[$story->part][$paragraph->index] ?? [];
                usort($spans, fn (array $a, array $b) => $b[0] <=> $a[0]);
                foreach ($spans as [$start, $end, $id]) {
                    $written = mb_substr($written, 0, $start).'{{'.$id.'}}'.mb_substr($written, $end);
                }
                $text[] = ['part' => $story->part, 'paragraph' => $paragraph->index, 'text' => $written];
            }
        }

        return $text;
    }
}
