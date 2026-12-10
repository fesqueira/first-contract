<?php

namespace App\Services\Docx\Alignment;

use App\Services\Docx\Data\Paragraph;

/**
 * Consecutive paragraphs of one document that belong to the same article.
 *
 * @internal used by ParagraphAligner
 */
final readonly class ParagraphGroup
{
    public const SIGNATURES = 'SIGNATURES';

    /**
     * @param  list<Paragraph>  $paragraphs
     */
    public function __construct(
        /** Unique within the document: the title, with "#2" added when a title repeats; null for the text before the first article. */
        public ?string $key,
        public ?string $title,
        public array $paragraphs,
    ) {}
}
