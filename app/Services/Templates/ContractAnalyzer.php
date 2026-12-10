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
     *
     * @throws \InvalidArgumentException with fewer than two files
     */
    public function analyse(array $documents, bool $useAi = true): TemplateAnalysis
    {
        if (count($documents) < 2) {
            throw new \InvalidArgumentException('A template needs at least two of your contracts, so the product can see what changes between them.');
        }

        $alignment = $this->aligner->align($documents);
        $mapping = $this->mapper->map($alignment, $this->detector->detect($alignment, $documents), $documents, $useAi);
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
