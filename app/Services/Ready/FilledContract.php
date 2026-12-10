<?php

namespace App\Services\Ready;

use App\Services\Docx\Data\DocxDocument;

/**
 * The contract file to be sent, as read back from disk: its paragraphs (body, headers, footers), the
 * text of its metadata parts, and the field instructions (PAGE, NUMPAGES) in each header and footer.
 */
final readonly class FilledContract
{
    /**
     * @param  array<string, string>  $metadata  text of docProps parts, by part name
     * @param  array<string, list<string>>  $instructions  field instructions, by header or footer part
     */
    public function __construct(
        public string $path,
        public DocxDocument $document,
        public array $metadata,
        public array $instructions,
        /** The title in the file details (docProps/core.xml), if any. */
        public ?string $title = null,
    ) {}
}
