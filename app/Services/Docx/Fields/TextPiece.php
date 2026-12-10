<?php

namespace App\Services\Docx\Fields;

/**
 * Part of a run between tabs or line breaks, without surrounding whitespace.
 */
final readonly class TextPiece
{
    public function __construct(
        public string $text,
        /** Offset in the paragraph text, in UTF-8 characters. */
        public int $start,
        public int $end,
    ) {}
}
