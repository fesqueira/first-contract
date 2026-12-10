<?php

namespace App\Services\Docx\Fields;

use App\Services\Docx\Data\DocxDocument;
use App\Services\Docx\Data\Paragraph;
use SplObjectStorage;

/**
 * Says which part (word/document.xml, word/header1.xml…) each paragraph of each document comes from.
 */
final class ParagraphParts
{
    /** @param  list<SplObjectStorage<Paragraph, string>>  $parts */
    private function __construct(private readonly array $parts) {}

    /** @param  list<DocxDocument>  $documents */
    public static function of(array $documents): self
    {
        $parts = [];
        foreach ($documents as $document) {
            $map = new SplObjectStorage;
            foreach ($document->stories as $story) {
                foreach ($story->paragraphs as $paragraph) {
                    $map[$paragraph] = $story->part;
                }
            }
            $parts[] = $map;
        }

        return new self($parts);
    }

    public function partOf(int $document, Paragraph $paragraph): string
    {
        return $this->parts[$document][$paragraph] ?? throw new \InvalidArgumentException('The paragraph does not belong to document '.$document.'.');
    }
}
