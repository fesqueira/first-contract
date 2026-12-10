<?php

namespace App\Services\Mapping;

use App\Services\Docx\Alignment\Alignment;
use App\Services\Docx\Alignment\AlignmentStatus;
use App\Services\Docx\Data\DocxDocument;
use App\Services\Docx\Fields\Field;
use App\Services\Docx\Fields\FieldOccurrence;
use App\Services\Docx\Fields\FieldSet;
use App\Services\Docx\Fields\ParagraphParts;
use App\Services\Docx\Fields\ValueLocation;

/**
 * Checks every suggestion against the files and the catalog before it is used (D5: AI suggests,
 * code verifies). A suggestion that fails is dropped and the reason is kept.
 *
 *  - The code must exist in the catalog, and the values must fit its type.
 *  - Values that change between files never take a buying company code.
 *  - A constant must be written, word for word, in every file, and its code must not be taken by
 *    a value that changes. One constant per code.
 *  - Per-contract prose must be a row whose wording differs, and its code must be long text.
 */
final class SuggestionVerifier
{
    public function __construct(
        private readonly Catalog $catalog,
        private readonly TypeChecker $types = new TypeChecker,
        private readonly ConstantLocator $constants = new ConstantLocator,
    ) {}

    /**
     * @param  list<DocxDocument>  $documents
     */
    public function verify(Suggestions $suggestions, Alignment $alignment, FieldSet $fields, array $documents): FieldMapping
    {
        $notes = [];
        $mapped = [];
        $used = [];

        foreach ($fields->fields as $field) {
            $suggestion = $suggestions->labelFor($field->id);
            $issues = [];
            $catalogField = $suggestion?->code === null ? null : $this->catalog->get($suggestion->code);
            if ($suggestion?->code !== null) {
                $problem = match (true) {
                    $catalogField === null => "“{$suggestion->code}” is not in the catalog.",
                    $catalogField->isBuyingCompany() => "{$catalogField->label} is the same in every file, but this value changes.",
                    ! $this->types->accepts($catalogField, $field->values) => "The values do not fit the {$catalogField->type} type of {$catalogField->label}.",
                    default => null,
                };
                if ($problem) {
                    $issues[] = 'Suggested '.$suggestion->code.', not used: '.$problem;
                    $catalogField = null;
                } elseif (isset($used[$catalogField->code])) {
                    $issues[] = "{$catalogField->label} is also suggested for {$used[$catalogField->code]}: check which one it is.";
                }
            }
            if ($catalogField) {
                $used[$catalogField->code] ??= $field->id;
            }
            $mapped[] = $this->mapped($field, FieldKind::Varies, $catalogField, $suggestions->source, $suggestion?->reason ?? 'No suggestion.', $issues);
        }

        $parts = ParagraphParts::of($documents);
        $constantCount = 0;
        foreach ($suggestions->constants as $suggestion) {
            $catalogField = $this->catalog->get($suggestion->code);
            $located = $this->constants->locate($suggestion->value, $alignment, $fields, $parts);
            $problem = match (true) {
                $catalogField === null => "“{$suggestion->code}” is not in the catalog",
                $catalogField->type === 'long_text' => "{$catalogField->label} is not a single value",
                isset($used[$catalogField->code]) => "{$catalogField->label} is already a value that changes ({$used[$catalogField->code]})",
                ! $this->types->accepts($catalogField, [$suggestion->value]) => "it does not fit the {$catalogField->type} type of {$catalogField->label}",
                $located === null => 'it is not written in every file',
                default => null,
            };
            if ($problem) {
                $notes[] = "Constant “{$suggestion->value}” for {$suggestion->code} not used: {$problem}.";

                continue;
            }
            $used[$catalogField->code] = 'C'.(++$constantCount);
            $field = new Field($used[$catalogField->code], array_fill(0, count($documents), $located['value']), $located['occurrences']);
            $mapped[] = $this->mapped($field, FieldKind::Constant, $catalogField, $suggestions->source, $suggestion->reason);
        }

        $proseCount = 0;
        foreach ($suggestions->prose as $suggestion) {
            if ($suggestion->code === null) {
                continue;
            }
            $row = $alignment->rows[$suggestion->row] ?? null;
            $catalogField = $this->catalog->get($suggestion->code);
            $problem = match (true) {
                $row === null => 'there is no such row',
                $row->status !== AlignmentStatus::WordingDiffers => 'the row is not one whose wording differs',
                $catalogField === null || $catalogField->type !== 'long_text' => "“{$suggestion->code}” is not a long text field",
                isset($used[$catalogField->code]) => "{$catalogField->label} is already used",
                default => null,
            };
            if ($problem) {
                $notes[] = "Row {$suggestion->row} as {$suggestion->code} not used: {$problem}.";

                continue;
            }
            $used[$catalogField->code] = 'P'.(++$proseCount);
            $mapped[] = $this->mapped($this->proseField($used[$catalogField->code], $suggestion->row, $alignment, $parts), FieldKind::Prose, $catalogField, $suggestions->source, $suggestion->reason);
        }

        return new FieldMapping($alignment->documents, $suggestions->source, $mapped, $notes);
    }

    private function mapped(Field $field, FieldKind $kind, ?CatalogField $catalogField, MappingSource $source, string $reason, array $issues = []): MappedField
    {
        return new MappedField($field, $kind, $catalogField?->code, $catalogField?->label, $catalogField?->type, $catalogField ? $source : null, $reason, $issues);
    }

    /** The whole paragraph of each document, as one value. */
    private function proseField(string $id, int $rowIndex, Alignment $alignment, ParagraphParts $parts): Field
    {
        $row = $alignment->rows[$rowIndex];
        $locations = array_map(fn ($paragraph, int $d) => new ValueLocation(
            $paragraph->text, $parts->partOf($d, $paragraph), $paragraph->index, 0, mb_strlen($paragraph->text),
            array_map(fn ($run) => $run->index, $paragraph->runs), true,
        ), $row->paragraphs, array_keys($row->paragraphs));

        return new Field($id, $row->texts(), [new FieldOccurrence($rowIndex, $row->story, $row->heading, $locations)]);
    }
}
