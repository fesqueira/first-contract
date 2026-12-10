<?php

namespace App\Services\Mapping;

/**
 * Builds what the AI receives (instructions, catalog, retrieved conditions, candidates) and the
 * JSON schema its answer must follow.
 */
final class MappingPrompt
{
    private const INSTRUCTIONS = <<<'TEXT'
        You map values found in a set of construction subcontracts to the merge fields of a catalog.
        The contracts come from one general contractor and were made by copying each other.
        You never write or rewrite contract text: you only label values that are already in it.

        You receive:
        - catalog: the merge fields you may use (code, label, type, description).
        - conditions: rules and guidance for this analysis. Follow them.
        - fields: values that change between the files, with the words around each place they appear (the value is between ⟦ ⟧).
        - rows: text that is the same in every file; values that change are shown as ⟦F1⟧. A row in a table says
          which column and row it sits in (in a signature table, the column says which party the line belongs to).
        - prose: paragraphs whose wording differs between the files, with the text that comes before them ("after").

        Answer with:
        - labels: one entry per field id, with the catalog code it fills, or null when no code fits. Never pick the
          closest code: only a code whose description and conditions match what the value is. Check the conditions
          before choosing a code for a date.
        - constants: values written in rows that fill a catalog code and are the same in every file. Go through every
          catalog code that no field took, one by one (every buying_company_ code in particular: name, address,
          signer name, signer title, license), and look for its value in all rows, including the table cells of the
          signature block. Return one entry for each value you find. Copy each value exactly as written in the row,
          without the surrounding words or its label ("Name:"). Give the row number.
        - prose: one entry per prose row: the long text code when the paragraph is per-contract content, or null when
          it is a legal clause whose wording changed. A paragraph that lists the work, systems, materials or drawings of
          this subcontractor and is completely different in every file is the scope description, even when it sits in
          the scope article. A legal clause sets obligations or rights (shall, must, liable) and only some words change.
        Keep each reason short (one sentence).
        TEXT;

    /**
     * @param  list<Condition>  $conditions
     * @param  list<string>  $documents
     * @return list<array{role: string, content: string}>
     */
    public function messages(MappingRequest $request, array $conditions, Catalog $catalog, array $documents): array
    {
        $payload = [
            'documents' => $documents,
            'catalog' => array_map(fn (CatalogField $f) => ['code' => $f->code, 'label' => $f->label, 'type' => $f->type, 'description' => $f->description], $catalog->all()),
            'conditions' => array_map(fn (Condition $c) => $c->asText(), $conditions),
            'fields' => array_map(fn (FieldCandidate $c) => [
                'id' => $c->field->id,
                'values' => $c->field->values,
                'contexts' => array_map(fn (ValueContext $x) => $x->asText(), $c->contexts),
            ], $request->fields),
            'rows' => array_map(fn (RowText $r) => array_filter(['row' => $r->row, 'heading' => $r->heading, 'position' => $r->position, 'text' => $r->text], fn ($v) => $v !== null), $request->rows),
            'prose' => array_map(fn (ProseCandidate $p) => ['row' => $p->row, 'heading' => $p->heading, 'after' => $p->context->before, 'texts' => $p->texts], $request->prose),
        ];

        return [
            ['role' => 'system', 'content' => self::INSTRUCTIONS],
            ['role' => 'user', 'content' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)],
        ];
    }

    /** @return array<string, mixed> */
    public function schema(MappingRequest $request, Catalog $catalog): array
    {
        $ids = array_map(fn (FieldCandidate $c) => $c->field->id, $request->fields);
        $code = ['type' => 'string', 'enum' => $catalog->codes()];
        $nullableCode = ['anyOf' => [$code, ['type' => 'null']]];
        $object = fn (array $properties) => [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => array_keys($properties),
            'properties' => $properties,
        ];

        return $object([
            'labels' => ['type' => 'array', 'items' => $object([
                'field_id' => $ids ? ['type' => 'string', 'enum' => $ids] : ['type' => 'string'],
                'code' => $nullableCode,
                'reason' => ['type' => 'string'],
            ])],
            'constants' => ['type' => 'array', 'items' => $object([
                'code' => $code,
                'value' => ['type' => 'string'],
                'row' => ['type' => 'integer'],
                'reason' => ['type' => 'string'],
            ])],
            'prose' => ['type' => 'array', 'items' => $object([
                'row' => ['type' => 'integer'],
                'code' => $nullableCode,
                'reason' => ['type' => 'string'],
            ])],
        ]);
    }
}
