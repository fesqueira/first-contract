<?php

namespace App\Services\Templates;

use App\Services\Deviations\Deviation;
use App\Services\Docx\Alignment\Alignment;
use App\Services\Docx\Data\DocxDocument;
use App\Services\Formats\Divergence;
use App\Services\Formats\FormattedSet;
use App\Services\Formats\RecencyRank;
use App\Services\Mapping\FieldMapping;
use App\Services\Wording\WordingDifference;

/** Everything the product found in the files of one template. */
final readonly class TemplateAnalysis
{
    /**
     * @param  list<DocxDocument>  $documents
     * @param  list<OddFile>  $oddFiles
     * @param  list<Divergence>  $divergences
     * @param  list<Deviation>  $deviations
     * @param  list<WordingDifference>  $wording
     */
    public function __construct(
        public array $documents,
        public Alignment $alignment,
        public FieldMapping $mapping,
        public FormattedSet $fields,
        public ?RecencyRank $recency,
        public array $oddFiles,
        public array $divergences,
        public array $deviations,
        public array $wording,
    ) {}

    /** The contract the template's layout and legal text come from: the most recent one, else the first. */
    public function base(): int
    {
        return $this->recency?->latest() ?? 0;
    }

    /** A name to offer for the template: the first line of the base contract, in title case ("Subcontract Agreement"). */
    public function suggestedName(): string
    {
        foreach ($this->documents[$this->base()]->body()->paragraphs as $paragraph) {
            $text = trim($paragraph->text);
            if ($text !== '') {
                $text = mb_strlen($text) > 60 ? mb_substr($text, 0, 60) : $text;

                return mb_convert_case(mb_strtolower($text), MB_CASE_TITLE);
            }
        }

        return 'My template';
    }
}
