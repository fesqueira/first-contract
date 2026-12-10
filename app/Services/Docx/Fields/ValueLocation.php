<?php

namespace App\Services\Docx\Fields;

/**
 * Where a value sits in one document.
 */
final readonly class ValueLocation
{
    /**
     * @param  list<int>  $runs  indexes of the runs that hold the value
     */
    public function __construct(
        public string $text,
        /** Package part, e.g. word/document.xml or word/footer1.xml. */
        public string $part,
        /** Index of the paragraph in its story. */
        public int $paragraph,
        /** Offset in the paragraph text, in UTF-8 characters. */
        public int $start,
        public int $end,
        public array $runs,
        /** True when the value is exactly those runs; false when it shares a run with other text ("Project: …"). */
        public bool $wholeRuns,
    ) {}
}
