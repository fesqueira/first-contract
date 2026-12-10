<?php

namespace App\Services\Mapping;

/** The text of an aligned row in the first document, with detected fields shown as ⟦F1⟧. */
final readonly class RowText
{
    public function __construct(
        public int $row,
        public ?string $heading,
        public string $text,
        /** "table cell, column CONTRACTOR:" for table paragraphs, so the AI knows whose line it is. */
        public ?string $position = null,
    ) {}
}
