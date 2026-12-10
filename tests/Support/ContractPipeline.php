<?php

namespace Tests\Support;

use App\Services\Docx\Alignment\Alignment;
use App\Services\Docx\Alignment\ParagraphAligner;
use App\Services\Docx\Data\DocxDocument;
use App\Services\Docx\Fields\FieldDetector;
use App\Services\Formats\FieldFormatter;
use App\Services\Formats\FormattedSet;
use App\Services\Mapping\FieldMapper;

/**
 * Runs read documents through alignment, field detection, mapping (rules, no AI) and formatting.
 */
final class ContractPipeline
{
    /** @param  list<DocxDocument>  $documents */
    public static function formats(array $documents): FormattedSet
    {
        return self::analyse($documents)['set'];
    }

    /**
     * @param  list<DocxDocument>  $documents
     * @return array{alignment: Alignment, set: FormattedSet}
     */
    public static function analyse(array $documents): array
    {
        $alignment = (new ParagraphAligner)->align($documents);
        $mapping = app(FieldMapper::class)->map($alignment, (new FieldDetector)->detect($alignment, $documents), $documents, useAi: false);

        return ['alignment' => $alignment, 'set' => (new FieldFormatter)->format($mapping)];
    }
}
