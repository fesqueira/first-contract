<?php

namespace App\Services\Job;

use App\Services\Mapping\Catalog;
use App\Services\Templates\StoredTemplate;

/**
 * When the job is for a project one of the template's contracts was for (same project name or number),
 * the project's details are taken from the most recent of those contracts, with their source. Only
 * project details: the subcontractor, the money and the dates are never carried over.
 */
final class ProjectPrefill
{
    public function __construct(private readonly Catalog $catalog) {}

    /**
     * @param  array<string, JobValue>  $values  what the notes gave, by field id
     * @return array<string, JobValue> the values with the project details added
     */
    public function fill(StoredTemplate $template, array $values): array
    {
        $project = array_values(array_filter($template->fields->primaries(), fn ($f) => $this->catalog->get((string) $f->mapped->code)?->role === 'project'));
        $keys = array_filter($project, fn ($f) => in_array($f->mapped->code, ['project_name', 'project_number'], true));

        $matches = [];
        foreach ($keys as $key) {
            $given = $values[$key->id()]->text ?? null;
            foreach ($key->mapped->field->values as $document => $written) {
                if ($given !== null && $this->same($given, $written)) {
                    $matches[$document] = true;
                }
            }
        }
        if ($matches === []) {
            return $values;
        }

        $document = $this->mostRecent($template, array_keys($matches));
        foreach ($project as $field) {
            if (! isset($values[$field->id()])) {
                $values[$field->id()] = new JobValue($field->id(), $field->mapped->field->values[$document], JobValue::EARLIER_CONTRACT, document: $document);
            }
        }

        return $values;
    }

    private function same(string $a, string $b): bool
    {
        $normal = fn (string $s) => mb_strtolower(trim(preg_replace('/\s+/u', ' ', $s)));

        return $normal($a) === $normal($b);
    }

    /** @param  list<int>  $documents */
    private function mostRecent(StoredTemplate $template, array $documents): int
    {
        usort($documents, fn (int $a, int $b) => ($template->documents[$b]['date'] ?? '') <=> ($template->documents[$a]['date'] ?? ''));

        return $documents[0];
    }
}
