<?php

namespace App\Services\Docx\Data;

/**
 * Direct formatting written on the run itself. Formatting inherited from
 * paragraph or character styles is not resolved here.
 */
final readonly class RunFormat
{
    public function __construct(
        public bool $bold = false,
        public bool $italic = false,
        public bool $underline = false,
        public bool $strike = false,
        /** Displayed in capitals although the stored text may be lowercase. */
        public bool $caps = false,
        public bool $smallCaps = false,
        /** Font size in points. */
        public ?float $size = null,
        public ?string $font = null,
        public ?string $color = null,
        public ?string $highlight = null,
        public ?string $styleId = null,
    ) {}
}
