<?php

namespace App\Services\Templates;

use App\Services\Deviations\DeviationDetector;
use App\Services\Docx\Alignment\ParagraphAligner;
use App\Services\Docx\Data\DocxDocument;
use App\Services\Docx\Fields\FieldDetector;
use App\Services\Formats\ContractRecency;
use App\Services\Formats\DivergenceChecker;
use App\Services\Formats\FieldFormatter;
use App\Services\Mapping\FieldMapper;
use App\Services\Mapping\KnownFields;
use App\Services\Mapping\KnownMapper;
use App\Services\Wording\WordingDetector;

/**
 * Analyses the files a person uploads to create a template: aligns the paragraphs, finds and maps the
 * fields, learns their formats, and finds files that do not belong, contradictions, deviations and
 * wording differences. Only these files count: each template has its own most recent contract.
 */
final class ContractAnalyzer
{
    public function __construct(
        private readonly FieldMapper $mapper,
        private readonly KnownMapper $knownMapper,
        private readonly DeviationDetector $deviations,
        private readonly OddFileCheck $oddFiles = new OddFileCheck,
        private readonly ParagraphAligner $aligner = new ParagraphAligner,
        private readonly FieldDetector $detector = new FieldDetector,
        private readonly FieldFormatter $formatter = new FieldFormatter,
        private readonly DivergenceChecker $divergences = new DivergenceChecker,
        private readonly WordingDetector $wording = new WordingDetector,
        private readonly ContractRecency $recency = new ContractRecency,
    ) {}

    /**
     * @param  list<DocxDocument>  $documents
     * @param  KnownFields|null  $known  the fields of a template analysed again: they keep their names, without AI
     *
     * @throws \InvalidArgumentException with fewer than two files
     */
    public function analyse(array $documents, bool $useAi = true, ?KnownFields $known = null): TemplateAnalysis
    {
        if (count($documents) < 2) {
            throw new \InvalidArgumentException('A template needs at least two of your contracts, so the product can see what changes between them.');
        }

        $alignment = $this->aligner->align($documents);
        $detected = $this->detector->detect($alignment, $documents);
        $mapping = $known === null
            ? $this->mapper->map($alignment, $detected, $documents, $useAi)
            : $this->knownMapper->map($alignment, $detected, $documents, $known);
        $set = $this->formatter->format($mapping);

        return new TemplateAnalysis(
            $documents,
            $alignment,
            $mapping,
            $set,
            $this->recency->rank($set),
            $this->oddFiles->check($documents),
            $this->divergences->check($set),
            $this->deviations->detect($set),
            $this->wording->detect($alignment, $set),
        );
    }
}
