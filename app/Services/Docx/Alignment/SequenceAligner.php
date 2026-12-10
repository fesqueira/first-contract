<?php

namespace App\Services\Docx\Alignment;

/**
 * Adds one document's paragraphs to the rows built from the documents before it:
 * scores every row–paragraph pair, finds the best pairs in order, then builds the rows.
 *
 * @internal used by ParagraphAligner
 */
final class SequenceAligner
{
    public function __construct(
        private readonly PairScorer $scorer = new PairScorer,
        private readonly OrderedMatcher $matcher = new OrderedMatcher,
        private readonly RowMerger $merger = new RowMerger,
    ) {}

    /**
     * @param  list<list<?AlignmentItem>>  $rows  each row has one slot per document
     * @param  list<AlignmentItem>  $items  the paragraphs of the document going into $slot
     * @return list<list<?AlignmentItem>>
     */
    public function add(array $rows, array $items, int $slot, int $documentCount): array
    {
        $scores = [];
        foreach ($rows as $i => $row) {
            foreach ($items as $j => $item) {
                $scores[$i][$j] = $this->scorer->score($row, $item);
            }
        }

        $steps = $this->matcher->match($scores, count($rows), count($items));

        return $this->merger->merge($rows, $items, $steps, $slot, $documentCount);
    }
}
