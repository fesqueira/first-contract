<?php

namespace App\Services\Templates;

use App\Services\Deviations\Deviation;
use App\Services\Docx\Fields\ValueLocation;
use App\Services\Formats\Divergence;
use App\Services\Formats\FormattedField;
use App\Services\Formats\TypedValue;
use App\Services\Wording\ClauseVariant;
use App\Services\Wording\WordingDifference;

/**
 * Writes a template as the array saved in its JSON file (format version 1).
 */
final class TemplateSerializer
{
    public const VERSION = 1;

    public function __construct(private readonly TemplateText $text = new TemplateText) {}

    /**
     * @param  list<string>  $files  where each uploaded file was copied, relative to the template folder
     * @return array<string, mixed>
     */
    public function fromAnalysis(string $id, string $name, TemplateAnalysis $analysis, array $files, string $now): array
    {
        $base = $analysis->base();

        return [
            'version' => self::VERSION,
            'id' => $id,
            'name' => $name,
            'created_at' => $now,
            'updated_at' => $now,
            'documents' => array_map(fn ($document, int $d) => [
                'name' => $document->name,
                'file' => $files[$d],
                'date' => $analysis->recency?->dates[$d],
            ], $analysis->documents, array_keys($analysis->documents)),
            'base' => $base,
            'recency_source' => $analysis->recency?->source,
            'mapping_source' => $analysis->mapping->source->value,
            'notes' => $analysis->mapping->notes,
            'fields' => array_map($this->field(...), $analysis->fields->fields),
            'odd_files' => array_map(fn (OddFile $o) => ['document' => $o->document, 'name' => $o->name, 'similarity' => $o->similarity], $analysis->oddFiles),
            'divergences' => array_map($this->divergence(...), $analysis->divergences),
            'deviations' => array_map($this->deviation(...), $analysis->deviations),
            'wording' => array_map($this->wording(...), $analysis->wording),
            'text' => $this->text->of($analysis->documents[$base], $base, $analysis->fields),
            'decisions' => (object) [],
            'wording_choices' => (object) [],
            'counsel_flags' => [],
        ];
    }

    /** @return array<string, mixed> */
    public function toArray(StoredTemplate $template, string $now): array
    {
        return [
            'version' => self::VERSION,
            'id' => $template->id,
            'name' => $template->name,
            'created_at' => $template->createdAt,
            'updated_at' => $now,
            'documents' => $template->documents,
            'base' => $template->base,
            'recency_source' => $template->recencySource,
            'mapping_source' => $template->mappingSource,
            'notes' => $template->notes,
            'fields' => array_map($this->field(...), $template->fields->fields),
            'odd_files' => array_map(fn (OddFile $o) => ['document' => $o->document, 'name' => $o->name, 'similarity' => $o->similarity], $template->oddFiles),
            'divergences' => array_map($this->divergence(...), $template->divergences),
            'deviations' => array_map($this->deviation(...), $template->deviations),
            'wording' => array_map($this->wording(...), $template->wording),
            'text' => $template->text,
            'decisions' => (object) array_map($this->value(...), $template->decisions),
            'wording_choices' => (object) $template->wordingChoices,
            'counsel_flags' => $template->counselFlags,
        ];
    }

    /** @return array<string, mixed> */
    private function field(FormattedField $field): array
    {
        $mapped = $field->mapped;

        return [
            'id' => $field->id(),
            'kind' => $field->kind->value,
            'variant_of' => $field->variantOf,
            'values' => array_map($this->value(...), $field->values),
            'mapped' => [
                'kind' => $mapped->kind->value,
                'code' => $mapped->code,
                'label' => $mapped->label,
                'type' => $mapped->type,
                'source' => $mapped->source?->value,
                'reason' => $mapped->reason,
                'issues' => $mapped->issues,
                'written' => $mapped->field->values,
            ],
            'slots' => array_map(fn ($slot) => [
                'format' => $slot->format->name(),
                'row' => $slot->occurrence->row,
                'story' => $slot->occurrence->story->value,
                'heading' => $slot->occurrence->heading,
                'uppercase' => $slot->occurrence->uppercase,
                'locations' => array_map(fn (ValueLocation $l) => [
                    'text' => $l->text, 'part' => $l->part, 'paragraph' => $l->paragraph,
                    'start' => $l->start, 'end' => $l->end, 'runs' => $l->runs, 'whole_runs' => $l->wholeRuns,
                ], $slot->occurrence->locations),
            ], $field->slots),
        ];
    }

    /** @return array{kind: string, value: string} */
    private function value(TypedValue $value): array
    {
        return ['kind' => $value->kind->value, 'value' => $value->value];
    }

    /** @return array<string, mixed> */
    private function divergence(Divergence $d): array
    {
        return ['document' => $d->document, 'fields' => $d->fields, 'message' => $d->message, 'severity' => $d->severity];
    }

    /** @return array<string, mixed> */
    private function deviation(Deviation $d): array
    {
        return [
            'field' => $d->field, 'code' => $d->code, 'label' => $d->label, 'values' => $d->values, 'dates' => $d->dates,
            'suggested_from' => $d->suggestedFrom, 'suggestion' => $d->suggestion ? $this->value($d->suggestion) : null, 'reason' => $d->reason,
        ];
    }

    /** @return array<string, mixed> */
    private function wording(WordingDifference $w): array
    {
        return [
            'row' => $w->row, 'story' => $w->story->value, 'heading' => $w->heading, 'kind' => $w->kind,
            'variants' => array_map(fn (ClauseVariant $v) => ['text' => $v->text, 'documents' => $v->documents], $w->variants),
            'dates' => $w->dates, 'suggested' => $w->suggested, 'anchors' => $w->anchors,
        ];
    }
}
