<?php

namespace App\Services\Ready;

use App\Services\Deviations\DecisionCheck;
use App\Services\Formats\Fill;
use App\Services\Formats\InputParser;
use App\Services\Formats\TypedValue;
use App\Services\Templates\StoredTemplate;

/**
 * Item 5: every value the earlier contracts disagree on (retainage 10%, 5%, 10%) has been confirmed by
 * Renee for this contract (D9). A confirmation counts only for the value it was given for: change the
 * value and it has to be confirmed again.
 */
final class DeviationsCheck
{
    public function __construct(
        private readonly DecisionCheck $decisions = new DecisionCheck,
        private readonly InputParser $parser = new InputParser,
    ) {}

    /**
     * @param  array<string, TypedValue>  $values  what goes into the contract, by field id
     * @param  list<Fill>  $fills
     */
    public function check(StoredTemplate $template, JobInput $job, array $values, array $fills): CheckResult
    {
        $title = 'Every difference from your earlier contracts is confirmed';
        if ($template->deviations === []) {
            return new CheckResult('deviations', $title, ['Your contracts agree on every business value: nothing to confirm.']);
        }

        $decided = [];
        foreach ($template->deviations as $deviation) {
            $field = $template->fields->field($deviation->field);
            $confirmed = $job->confirmations[$deviation->field] ?? null;
            if ($field !== null && $confirmed !== null && ($value = $this->parser->parse($field->kind, $confirmed)) !== null) {
                $decided[$deviation->field] = $value;
            }
        }
        $problems = $this->decisions->problems($template->deviations, $decided, $values);
        $problems = array_map(fn (string $p) => str_replace(': the value in the contract is not the one decided.', ' changed after it was confirmed: confirm it again.', $p), $problems);

        $passed = [];
        if ($problems === []) {
            foreach ($template->deviations as $deviation) {
                $written = $this->written($fills, $deviation->field);
                $passed[] = ($deviation->label ?? $deviation->field).': '.($written ?? 'the value').' confirmed for this contract.';
            }
        }

        return new CheckResult('deviations', $title, $passed, $problems);
    }

    private function written(array $fills, string $field): ?string
    {
        foreach ($fills as $fill) {
            if ($fill->field === $field) {
                return $fill->text;
            }
        }

        return null;
    }
}
