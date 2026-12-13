<?php

namespace App\Services\Mapping;

use App\Services\Docx\Alignment\Alignment;
use App\Services\Docx\Alignment\AlignmentStatus;
use App\Services\Docx\Data\DocxDocument;
use App\Services\Docx\Fields\FieldSet;

/**
 * Names the fields of a template analysed again with the names it already has: no AI call, and nothing
 * Renee has seen is renamed. The names go through the same verification as any other suggestion.
 */
final class KnownMapper
{
    public function __construct(private readonly SuggestionVerifier $verifier) {}

    /** @param  list<DocxDocument>  $documents  the documents the alignment was made from */
    public function map(Alignment $alignment, FieldSet $fields, array $documents, KnownFields $known): FieldMapping
    {
        $labels = [];
        foreach ($fields->fields as $field) {
            $match = $known->match($field, FieldKind::Varies);
            $labels[] = new LabelSuggestion($field->id, $match?->mapped->code, $match?->mapped->reason ?? 'Not a field of the template.');
        }

        $constants = $prose = [];
        foreach ($known->set->fields as $field) {
            $mapped = $field->mapped;
            if ($mapped->code === null) {
                continue;
            }
            if ($mapped->kind === FieldKind::Constant) {
                $constants[] = new ConstantSuggestion($mapped->code, $mapped->field->values[0], $mapped->field->occurrences[0]->row, $mapped->reason);
            } elseif ($mapped->kind === FieldKind::Prose) {
                foreach ($alignment->rows as $i => $row) {
                    if ($row->status === AlignmentStatus::WordingDiffers && $known->sameValues($mapped->field->values, $row->texts())) {
                        $prose[] = new ProseSuggestion($i, $mapped->code, $mapped->reason);
                        break;
                    }
                }
            }
        }

        return $this->verifier->verify(new Suggestions($known->source, $labels, $constants, $prose), $alignment, $fields, $documents);
    }
}
