<?php

namespace App\Services\Docx\Alignment;

/**
 * Decides whether a paragraph may join a row, and how well it fits.
 *
 * Allowed when the paragraph sits in the same table cell as one already in the
 * row, has the same comparison text, or reaches the minimum similarity.
 *
 * @internal used by SequenceAligner
 */
final class PairScorer
{
    public function __construct(private readonly float $minimumSimilarity = 0.5) {}

    /**
     * @param  list<?AlignmentItem>  $row  one slot per document
     * @return float|null from the minimum similarity to 1, or null when they may not be paired
     */
    public function score(array $row, AlignmentItem $item): ?float
    {
        $best = 0.0;
        foreach ($row as $present) {
            if ($present === null) {
                continue;
            }
            if ($item->location !== null && $present->location === $item->location) {
                return 1.0;
            }
            $best = max($best, $present->text === $item->text ? 1.0 : TextSimilarity::ratio($present->text, $item->text));
        }

        return $best >= $this->minimumSimilarity && $best > 0.0 ? $best : null;
    }
}
