<?php

namespace App\Services\Ready;

use App\Services\Mapping\FieldKind;
use App\Services\Templates\StoredTemplate;

/**
 * Item 1: every field has a confirmed value; none is blank or carried over from an old contract.
 * Suggestions count only once Renee has checked them, and no value of an earlier contract may be left
 * in the text.
 */
final class FieldsConfirmedCheck
{
    private const UNCHECKED = ['suggested', 'next_number'];

    /**
     * @param  array<string, array<string, mixed>>  $fieldChecks  ValueCheck's answer per field
     * @param  list<array{value: string, document: string, where: string}>  $leftovers  found in the body
     */
    public function check(StoredTemplate $template, JobInput $job, array $fieldChecks, array $leftovers): CheckResult
    {
        $problems = [];
        $count = 0;
        foreach ($template->fields->primaries() as $field) {
            if ($field->mapped->kind === FieldKind::Constant) {
                continue;
            }
            $count++;
            $label = $field->mapped->label ?? $field->id();
            $answer = $fieldChecks[$field->id()] ?? ['ok' => false, 'problem' => 'Missing.'];
            if (! $answer['ok']) {
                $problems[] = "{$label}: {$answer['problem']}";
            } elseif (in_array($job->sources[$field->id()] ?? null, self::UNCHECKED, true)) {
                $problems[] = "{$label}: the suggested value has not been checked yet.";
            }
        }
        foreach ($leftovers as $leftover) {
            $problems[] = "“{$leftover['value']}” from {$leftover['document']} is still in the contract.";
        }

        $passed = $problems === [] ? [
            "All {$count} values of this job are filled in and checked.",
            'No name, number or amount from an earlier contract is left in the text.',
        ] : [];

        return new CheckResult('fields', 'Every value is filled in and confirmed', $passed, $problems);
    }
}
