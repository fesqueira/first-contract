<?php

namespace App\Services\Docx\Data;

final readonly class HeaderFooterReference
{
    public function __construct(
        /** header or footer. */
        public StoryType $kind,
        /** default, first (first page) or even (even pages). */
        public string $variant,
        public string $relationshipId,
        public string $part,
        /** True when the section does not define it and reuses the previous section's. */
        public bool $inherited,
        /**
         * True when Word actually shows it: default always, first only when the section
         * has a different first page, even only when the document has different even pages.
         */
        public bool $active,
    ) {}
}
