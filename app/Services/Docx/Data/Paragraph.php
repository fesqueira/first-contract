<?php

namespace App\Services\Docx\Data;

final readonly class Paragraph
{
    /**
     * @param  list<Run>  $runs
     */
    public function __construct(
        /** Position in the story, in document order, from 0. Empty paragraphs are kept. */
        public int $index,
        /** Visible text: the runs' text joined in order. */
        public string $text,
        public array $runs,
        /** XPath of the w:p element inside its part. */
        public string $nodePath,
        public ?string $styleId = null,
        /** Set when the paragraph sits inside a table cell. */
        public ?TableCellLocation $cell = null,
        /** Section the paragraph belongs to (body only). */
        public ?int $section = null,
        /** Automatic list numbering: the number itself is not part of the text. */
        public ?int $numberingId = null,
        public ?int $numberingLevel = null,
        public bool $inTextbox = false,
    ) {}
}
