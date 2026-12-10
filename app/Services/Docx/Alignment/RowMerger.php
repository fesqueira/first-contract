<?php

namespace App\Services\Docx\Alignment;

/**
 * Builds the new rows from the matching steps.
 *
 * Between two pairs (or the start and end of the group), a lone unpaired row and
 * a lone unpaired paragraph are paired whatever their similarity: that is where
 * per-contract text such as a scope description sits. Other unpaired paragraphs
 * become new rows, placed after the unpaired rows of the same gap.
 *
 * @internal used by SequenceAligner
 */
final class RowMerger
{
    /**
     * @param  list<list<?AlignmentItem>>  $rows  each row has one slot per document
     * @param  list<AlignmentItem>  $items  the paragraphs of the document going into $slot
     * @param  list<array{0: ?int, 1: ?int}>  $steps  from OrderedMatcher
     * @return list<list<?AlignmentItem>>
     */
    public function merge(array $rows, array $items, array $steps, int $slot, int $documentCount): array
    {
        $merged = [];
        $gapRows = [];
        $gapItems = [];

        foreach ($steps as [$rowIndex, $itemIndex]) {
            if ($rowIndex !== null && $itemIndex !== null) {
                array_push($merged, ...$this->closeGap($gapRows, $gapItems, $slot, $documentCount));
                $gapRows = $gapItems = [];
                $row = $rows[$rowIndex];
                $row[$slot] = $items[$itemIndex];
                $merged[] = $row;
            } elseif ($rowIndex !== null) {
                $gapRows[] = $rows[$rowIndex];
            } else {
                $gapItems[] = $items[$itemIndex];
            }
        }

        return [...$merged, ...$this->closeGap($gapRows, $gapItems, $slot, $documentCount)];
    }

    /**
     * @param  list<list<?AlignmentItem>>  $gapRows
     * @param  list<AlignmentItem>  $gapItems
     * @return list<list<?AlignmentItem>>
     */
    private function closeGap(array $gapRows, array $gapItems, int $slot, int $documentCount): array
    {
        if (count($gapRows) === 1 && count($gapItems) === 1) {
            $gapRows[0][$slot] = $gapItems[0];

            return $gapRows;
        }

        foreach ($gapItems as $item) {
            $row = array_fill(0, $documentCount, null);
            $row[$slot] = $item;
            $gapRows[] = $row;
        }

        return $gapRows;
    }
}
