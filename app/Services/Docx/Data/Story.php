<?php

namespace App\Services\Docx\Data;

/**
 * One XML part with text: the main document, or one header or footer part.
 */
final readonly class Story
{
    /**
     * @param  list<Paragraph>  $paragraphs
     */
    public function __construct(
        public StoryType $type,
        /** Path of the part inside the package, e.g. word/header1.xml. */
        public string $part,
        public array $paragraphs,
        /** Relationship id the sections use to point at this part (headers and footers). */
        public ?string $relationshipId = null,
    ) {}

    public function text(): string
    {
        return implode("\n", array_map(fn (Paragraph $p) => $p->text, $this->paragraphs));
    }
}
