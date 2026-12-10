<?php

namespace App\Services\Docx\Fields;

use App\Services\Docx\Alignment\Alignment;
use App\Services\Docx\Alignment\AlignmentStatus;
use App\Services\Docx\Data\DocxDocument;

/**
 * Finds the fields of a set of aligned contracts: the values that change from one
 * contract to the next, where each one sits (down to the runs), grouped so a value
 * repeated across the contract is one field.
 *
 * Only values_differ rows are read. Rows whose wording differs (the scope description)
 * are left to the AI step (T13), which also tells constant values apart and maps fields
 * to catalog codes.
 */
final class FieldDetector
{
    public function __construct(
        private readonly RowValueFinder $finder = new RowValueFinder,
        private readonly RunLocator $runs = new RunLocator,
        private readonly FieldGrouper $grouper = new FieldGrouper,
    ) {}

    /**
     * @param  list<DocxDocument>  $documents  the documents the alignment was made from, in the same order
     */
    public function detect(Alignment $alignment, array $documents): FieldSet
    {
        if (count($documents) !== count($alignment->documents)) {
            throw new \InvalidArgumentException('Pass the documents the alignment was made from.');
        }
        $parts = ParagraphParts::of($documents);

        $occurrences = [];
        foreach ($alignment->rows as $index => $row) {
            if ($row->status !== AlignmentStatus::ValuesDiffer) {
                continue;
            }
            foreach ($this->finder->find($row->paragraphs) as $spans) {
                $locations = [];
                foreach ($spans as $d => [$start, $end]) {
                    $paragraph = $row->paragraphs[$d];
                    ['runs' => $runs, 'wholeRuns' => $whole] = $this->runs->locate($paragraph, $start, $end);
                    $locations[] = new ValueLocation(
                        mb_substr($paragraph->text, $start, $end - $start),
                        $parts->partOf($d, $paragraph),
                        $paragraph->index,
                        $start,
                        $end,
                        $runs,
                        $whole,
                    );
                }
                $occurrences[] = new FieldOccurrence($index, $row->story, $row->heading, $locations);
            }
        }

        return new FieldSet($alignment->documents, $this->grouper->group($occurrences));
    }
}
