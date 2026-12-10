<?php

namespace App\Services\Job;

use App\Services\Templates\StoredTemplate;

/**
 * Suggests the subcontract number that comes next for the job's project: the earlier numbers of that
 * project ("NB-2026-047-SC-005") with the last figure counted up ("NB-2026-047-SC-006"). A suggestion
 * only: Renee confirms it, and a number already used is refused by ValueCheck.
 */
final class NextSubcontractNumber
{
    /**
     * @param  array<string, JobValue>  $values  the job's values so far, by field id
     * @return array<string, JobValue> the values with the suggested number, when one can be worked out
     */
    public function suggest(StoredTemplate $template, array $values): array
    {
        $number = $template->fields->forCode('scope_contract_number');
        $project = $template->fields->forCode('project_number');
        $projectNumber = $project ? trim($values[$project->id()]->text ?? '') : '';
        if ($number === null || $projectNumber === '' || isset($values[$number->id()])) {
            return $values;
        }

        $latest = null;
        foreach ($number->mapped->field->values as $document => $written) {
            if (str_starts_with(mb_strtolower($written), mb_strtolower($projectNumber)) && preg_match('/(\d+)$/', $written, $m)
                && ($latest === null || (int) $m[1] > $latest['count'])) {
                $latest = ['count' => (int) $m[1], 'digits' => strlen($m[1]), 'written' => $written, 'document' => $document];
            }
        }
        if ($latest === null) {
            return $values;
        }

        $next = substr($latest['written'], 0, -$latest['digits']).str_pad((string) ($latest['count'] + 1), $latest['digits'], '0', STR_PAD_LEFT);
        $values[$number->id()] = new JobValue($number->id(), $next, JobValue::NEXT_NUMBER, $latest['written'], $latest['document']);

        return $values;
    }
}
