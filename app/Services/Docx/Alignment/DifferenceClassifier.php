<?php

namespace App\Services\Docx\Alignment;

/**
 * Gives an aligned row its status from the texts of its paragraphs.
 * Text only: formatting and run boundaries never count.
 */
final class DifferenceClassifier
{
    /**
     * @param  list<?string>  $texts  one per document, null where the document has no paragraph
     */
    public function classify(array $texts): AlignmentStatus
    {
        if (in_array(null, $texts, true)) {
            return AlignmentStatus::OnlyInSome;
        }

        $comparable = array_values(array_unique(array_map(ComparisonText::of(...), $texts)));
        if (count($comparable) === 1) {
            return AlignmentStatus::Identical;
        }

        $reference = $comparable[0];
        foreach (array_slice($comparable, 1) as $other) {
            foreach (WordDiff::segments($reference, $other) as [$a, $b]) {
                if (! ValuePattern::matches($a) || ! ValuePattern::matches($b)) {
                    return AlignmentStatus::WordingDiffers;
                }
            }
        }

        return AlignmentStatus::ValuesDiffer;
    }
}
