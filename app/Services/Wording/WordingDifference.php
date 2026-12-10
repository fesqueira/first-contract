<?php

namespace App\Services\Wording;

use App\Services\Docx\Data\StoryType;

/**
 * A clause that is not worded the same in every contract: reworded, or added in some and missing
 * in others. The person picks the wording for the standard; counsel can be asked to check it.
 */
final readonly class WordingDifference
{
    public const REWORDED = 'reworded';

    public const ADDED_OR_REMOVED = 'added_or_removed';

    /**
     * @param  list<ClauseVariant>  $variants  the most recent contract's wording first
     * @param  list<?string>  $dates  each contract's date (Y-m-d) when known, by document index
     */
    public function __construct(
        /** Index of the row in Alignment->rows. */
        public int $row,
        public StoryType $story,
        public ?string $heading,
        public string $kind,
        public array $variants,
        public array $dates,
        /** Index in $variants of the suggested wording: the most recent contract's. Null when that cannot be told. */
        public ?int $suggested,
        /**
         * For each contract that lacks the clause, the paragraph (index in that story) after which it
         * would go there: the paragraph of the nearest row above that this contract has; -1 when it would
         * be the first. Null for the contracts that have it. Lets a chosen clause be added in the right place.
         *
         * @var list<?int>
         */
        public array $anchors = [],
    ) {}
}
