<?php

namespace App\Services\Docx\Alignment;

use App\Services\Docx\Data\Paragraph;

/**
 * A paragraph ready to be aligned: its comparison text and, in a table, its cell position.
 *
 * @internal used by SequenceAligner
 */
final readonly class AlignmentItem
{
    public function __construct(
        public Paragraph $paragraph,
        public string $text,
        /** "t{table}:r{row}:c{cell}:p{n}" relative to the group, or null outside tables. */
        public ?string $location,
    ) {}
}
