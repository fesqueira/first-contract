<?php

namespace App\Services\Job;

use App\Services\Formats\FormattedField;
use App\Services\Mapping\Catalog;
use App\Services\Mapping\FieldKind;
use App\Services\Templates\StoredTemplate;

/**
 * The form Renee fills for a new contract: one entry per value that changes from contract to contract,
 * grouped in plain words. Values written in two ways (the amount in words, the date in figures) are not
 * asked twice; values the same in every contract (Northgate's own details) are shown, not asked.
 */
final class JobForm
{
    public const GROUPS = [
        'subcontractor' => 'Subcontractor',
        'project' => 'Project',
        'work' => 'The work',
        'money' => 'Money and dates',
        'signer' => 'Signer',
        'other' => 'Other details',
    ];

    /** Fields Renee decides for each contract, where seeing what earlier contracts used helps (the numbering, the retainage). */
    private const SHOW_EARLIER = ['scope_contract_number', 'scope_retainage_percent'];

    public function __construct(private readonly Catalog $catalog) {}

    /** @return array{groups: list<array{id: string, title: string, fields: list<array<string, mixed>>}>, fixed: list<array{label: string, value: string}>, initial: array<string, array<string, mixed>>} */
    public function of(StoredTemplate $template): array
    {
        $groups = array_fill_keys(array_keys(self::GROUPS), []);
        $fixed = [];

        foreach ($template->fields->fields as $field) {
            if ($field->variantOf !== null) {
                continue;
            }
            if ($field->mapped->kind === FieldKind::Constant) {
                $fixed[] = ['label' => $field->mapped->label ?? $field->id(), 'value' => $field->mapped->field->values[$template->base]];

                continue;
            }
            $groups[$this->group($field)][] = $this->entry($template, $field);
        }

        foreach ($groups as $id => $fields) {
            usort($groups[$id], fn (array $a, array $b) => $a['order'] <=> $b['order']);
        }

        return [
            'groups' => array_values(array_filter(array_map(
                fn (string $id) => ['id' => $id, 'title' => self::GROUPS[$id], 'fields' => $groups[$id]],
                array_keys(self::GROUPS),
            ), fn (array $g) => $g['fields'] !== [])),
            'fixed' => $fixed,
            'initial' => (object) $this->initial($template),
        ];
    }

    /**
     * Values the form starts with: the effective date is the day the contract is made, unless Renee
     * changes it. Nothing else is filled before she gives the job's details.
     *
     * @return array<string, array<string, mixed>>
     */
    private function initial(StoredTemplate $template): array
    {
        $effective = $template->fields->forCode('contract_effective_date');

        return $effective && $effective->variantOf === null
            ? [$effective->id() => (new JobValue($effective->id(), now()->format('F j, Y'), JobValue::TODAY))->toArray()]
            : [];
    }

    private function group(FormattedField $field): string
    {
        $code = (string) $field->mapped->code;
        $role = $this->catalog->get($code)?->role;

        return match (true) {
            str_contains($code, 'signer') => 'signer',
            $role === 'party' => 'subcontractor',
            $role === 'project' => 'project',
            in_array($code, ['scope_name', 'scope_description', 'scope_contract_number'], true) => 'work',
            $role === 'job', $role === 'term' => 'money',
            default => 'other',
        };
    }

    /** @return array<string, mixed> */
    private function entry(StoredTemplate $template, FormattedField $field): array
    {
        $codes = $this->catalog->codes();
        $code = $field->mapped->code;

        return [
            'id' => $field->id(),
            'code' => $code,
            'label' => $field->mapped->label ?? 'Value written as “'.$field->mapped->field->values[$template->base].'”',
            'kind' => $field->kind->value,
            'long' => $field->mapped->kind === FieldKind::Prose,
            'example' => $this->example($field),
            'earlier' => in_array($code, self::SHOW_EARLIER, true) ? $this->earlier($template, $field) : [],
            'order' => $code === null ? PHP_INT_MAX : (int) array_search($code, $codes, true),
        ];
    }

    /** @return list<array{document: int, text: string}> the value in each contract, most recent first */
    private function earlier(StoredTemplate $template, FormattedField $field): array
    {
        $earlier = array_map(fn (string $text, int $d) => ['document' => $d, 'text' => $text], $field->mapped->field->values, array_keys($field->mapped->field->values));
        usort($earlier, fn (array $a, array $b) => ($template->documents[$b['document']]['date'] ?? '') <=> ($template->documents[$a['document']]['date'] ?? ''));

        return $earlier;
    }

    /** How to type it, never an earlier contract's value: nothing is carried over without Renee typing it. */
    private function example(FormattedField $field): string
    {
        return match ($field->kind->value) {
            'date' => 'e.g. July 13, 2026',
            'money' => 'e.g. $638,000',
            'percent' => 'e.g. 10%',
            default => '',
        };
    }
}
