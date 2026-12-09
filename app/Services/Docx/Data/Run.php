<?php

namespace App\Services\Docx\Data;

/**
 * A run of visible text. Runs with no visible text (empty runs, field codes,
 * tracked deletions, hidden text) are left out.
 */
final readonly class Run
{
    public function __construct(
        /** Position among the visible runs of the paragraph, from 0. */
        public int $index,
        public string $text,
        /** Offset of the first character in the paragraph text, in UTF-8 characters. */
        public int $start,
        /** Offset just past the last character (exclusive). */
        public int $end,
        public RunFormat $format,
        /** XPath of the w:r element inside its part, e.g. /w:document/w:body/w:p[3]/w:r[2]. */
        public string $nodePath,
        /** Set when this text is the displayed result of a field, e.g. "PAGE" or "NUMPAGES". */
        public ?string $field = null,
        /** True when the run is a tracked insertion that has not been accepted yet. */
        public bool $inserted = false,
    ) {}
}
