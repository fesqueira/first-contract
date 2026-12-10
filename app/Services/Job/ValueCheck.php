<?php

namespace App\Services\Job;

use App\Services\Formats\FormattedField;
use App\Services\Formats\InputParser;
use App\Services\Formats\TypedValue;
use App\Services\Templates\StoredTemplate;

/**
 * Reads what Renee typed for each field and shows how the contract will write it, in every format it
 * appears in ("$638,000" → "$638,000.00" and "Six Hundred Thirty-Eight Thousand and 00/100 Dollars").
 * Nothing is written for a value that cannot be read: the form says why.
 */
final class ValueCheck
{
    public function __construct(private readonly InputParser $parser = new InputParser) {}

    /**
     * @param  array<string, string|null>  $inputs  by field id
     * @return array{fields: array<string, array<string, mixed>>, values: array<string, TypedValue>}
     */
    public function check(StoredTemplate $template, array $inputs): array
    {
        $fields = [];
        $values = [];
        foreach ($template->fields->primaries() as $field) {
            if (! array_key_exists($field->id(), $inputs)) {
                continue;
            }
            $input = trim((string) $inputs[$field->id()]);
            if ($input === '') {
                $fields[$field->id()] = ['ok' => false, 'problem' => 'Missing.'];

                continue;
            }
            if (($used = $this->alreadyUsed($template, $field, $input)) !== null) {
                $fields[$field->id()] = ['ok' => false, 'problem' => "Already used in {$used}: each subcontract needs its own number."];

                continue;
            }
            $value = $this->parser->parse($field->kind, $input);
            if ($value === null) {
                $fields[$field->id()] = ['ok' => false, 'problem' => $this->problem($field->kind->value)];

                continue;
            }

            $written = [];
            foreach ([$field, ...$template->fields->variantsOf($field->id())] as $spelling) {
                foreach ($spelling->slots as $slot) {
                    $text = $slot->format->render($value);
                    if ($text !== null && $slot->format->name() !== 'text:capitals') {
                        $written[$text] = true;
                    }
                }
            }
            if ($written === []) {
                $fields[$field->id()] = ['ok' => false, 'problem' => 'This value cannot be written in the way your contracts write it.'];

                continue;
            }
            $values[$field->id()] = $value;
            $fields[$field->id()] = ['ok' => true, 'value' => ['kind' => $value->kind->value, 'value' => $value->value], 'written' => array_keys($written)];
        }

        return ['fields' => $fields, 'values' => $values];
    }

    /** The contract that already has this subcontract number, if any. */
    private function alreadyUsed(StoredTemplate $template, FormattedField $field, string $input): ?string
    {
        if ($field->mapped->code !== 'scope_contract_number') {
            return null;
        }
        foreach ($field->mapped->field->values as $document => $written) {
            if (mb_strtolower(trim($written)) === mb_strtolower($input)) {
                return $template->documents[$document]['name'];
            }
        }

        return null;
    }

    private function problem(string $kind): string
    {
        return match ($kind) {
            'date' => 'Write a date, for example July 13, 2026 or 7/13/2026.',
            'money' => 'Write an amount, for example $638,000 or 638000.00.',
            'percent' => 'Write a percentage, for example 10% or ten percent.',
            default => 'Missing.',
        };
    }
}
