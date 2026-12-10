<?php

namespace App\Services\Templates;

use App\Services\Deviations\Deviation;
use App\Services\Docx\Data\StoryType;
use App\Services\Docx\Fields\Field;
use App\Services\Docx\Fields\FieldOccurrence;
use App\Services\Docx\Fields\ValueLocation;
use App\Services\Formats\Divergence;
use App\Services\Formats\FormatCatalog;
use App\Services\Formats\FormattedField;
use App\Services\Formats\FormattedSet;
use App\Services\Formats\Slot;
use App\Services\Formats\TypedValue;
use App\Services\Formats\ValueKind;
use App\Services\Mapping\FieldKind;
use App\Services\Mapping\MappedField;
use App\Services\Mapping\MappingSource;
use App\Services\Wording\ClauseVariant;
use App\Services\Wording\WordingDifference;

/**
 * Reads a template's JSON array back into the objects the rest of the product works with.
 */
final class TemplateHydrator
{
    public function __construct(private readonly FormatCatalog $formats = new FormatCatalog) {}

    /** @param  array<string, mixed>  $data */
    public function hydrate(array $data): StoredTemplate
    {
        if (($data['version'] ?? null) !== TemplateSerializer::VERSION) {
            throw new \UnexpectedValueException('This template was saved in a format this version cannot read.');
        }
        $names = array_column($data['documents'], 'name');

        return new StoredTemplate(
            $data['id'],
            $data['name'],
            $data['created_at'],
            $data['updated_at'],
            $data['documents'],
            $data['base'],
            $data['recency_source'],
            $data['mapping_source'],
            $data['notes'],
            new FormattedSet($names, array_map($this->field(...), $data['fields'])),
            array_map(fn (array $o) => new OddFile($o['document'], $o['name'], (float) $o['similarity']), $data['odd_files']),
            array_map(fn (array $d) => new Divergence($d['document'], $d['fields'], $d['message'], $d['severity']), $data['divergences']),
            array_map(fn (array $d) => new Deviation(
                $d['field'], $d['code'], $d['label'], $d['values'], $d['dates'], $d['suggested_from'],
                $d['suggestion'] ? $this->value($d['suggestion']) : null, $d['reason'],
            ), $data['deviations']),
            array_map(fn (array $w) => new WordingDifference(
                $w['row'], StoryType::from($w['story']), $w['heading'], $w['kind'],
                array_map(fn (array $v) => new ClauseVariant($v['text'], $v['documents']), $w['variants']),
                $w['dates'], $w['suggested'], $w['anchors'] ?? [],
            ), $data['wording']),
            $data['text'],
            array_map($this->value(...), (array) $data['decisions']),
            array_map('intval', (array) $data['wording_choices']),
            $data['counsel_flags'],
        );
    }

    /** @param  array<string, mixed>  $data */
    private function field(array $data): FormattedField
    {
        $slots = array_map(fn (array $s) => new Slot(
            new FieldOccurrence($s['row'], StoryType::from($s['story']), $s['heading'], array_map(
                fn (array $l) => new ValueLocation($l['text'], $l['part'], $l['paragraph'], $l['start'], $l['end'], $l['runs'], $l['whole_runs']),
                $s['locations'],
            ), $s['uppercase']),
            $this->formats->byName($s['format']),
        ), $data['slots']);

        $m = $data['mapped'];
        $mapped = new MappedField(
            new Field($data['id'], $m['written'], array_map(fn (Slot $slot) => $slot->occurrence, $slots)),
            FieldKind::from($m['kind']),
            $m['code'],
            $m['label'],
            $m['type'],
            $m['source'] === null ? null : MappingSource::from($m['source']),
            $m['reason'],
            $m['issues'],
        );

        return new FormattedField($mapped, ValueKind::from($data['kind']), array_map($this->value(...), $data['values']), $slots, $data['variant_of']);
    }

    /** @param  array{kind: string, value: string}  $data */
    private function value(array $data): TypedValue
    {
        return match (ValueKind::from($data['kind'])) {
            ValueKind::Text => TypedValue::text($data['value']),
            ValueKind::Date => TypedValue::date(new \DateTimeImmutable($data['value'])),
            ValueKind::Money => TypedValue::money((int) $data['value']),
            ValueKind::Percent => TypedValue::percent($data['value']),
        };
    }
}
