<?php

namespace App\Services\Docx\Alignment;

use App\Services\Docx\Data\Paragraph;
use App\Services\Docx\Data\StoryType;

/**
 * Paragraphs that say the same thing in each document, one slot per document.
 */
final readonly class AlignedRow
{
    /**
     * @param  list<?Paragraph>  $paragraphs  one slot per document, null where the document has no matching paragraph
     */
    public function __construct(
        public StoryType $story,
        /** Title of the article the row sits in ("PAYMENT", "SIGNATURES"); null before the first article and in headers and footers. */
        public ?string $heading,
        public array $paragraphs,
        public AlignmentStatus $status,
        /** Lowest similarity between the paragraphs present (0 when fewer than two are present). */
        public float $similarity,
    ) {}

    /** @return list<?string> */
    public function texts(): array
    {
        return array_map(fn (?Paragraph $p) => $p?->text, $this->paragraphs);
    }
}
