<?php

namespace App\Services\Ready;

use App\Services\Formats\Change;
use App\Services\Formats\ChangeReport;
use App\Services\Formats\TypedValue;
use App\Services\Mapping\Catalog;
use App\Services\Mapping\CatalogField;
use App\Services\Templates\StoredTemplate;

/**
 * Screen 6: this contract's values next to the earlier contracts (ChangeReport), so Renee confirms them
 * before the contract can be downloaded. Business terms (retainage) come first, then the job's own
 * values. "Same" means the same as the most recent contract; what the others say is always listed.
 */
final class ContractComparison
{
    public const SAME = 'same';

    public const DIFFERENT = 'different';

    /** The most recent contract cannot be told and the contracts disagree: no reference to compare with. */
    public const UNKNOWN = 'unknown';

    public function __construct(
        private readonly Catalog $catalog,
        private readonly ChangeReport $report = new ChangeReport,
    ) {}

    /**
     * @param  array<string, TypedValue>  $values  what goes into the contract, by field id
     * @return array{terms: list<array<string, mixed>>, values: list<array<string, mixed>>}
     */
    public function of(StoredTemplate $template, array $values): array
    {
        $terms = $others = [];
        foreach ($this->report->compare($template->fields, $values) as $change) {
            $role = $change->code === null ? null : $this->catalog->get($change->code)?->role;
            if ($role === CatalogField::TERM) {
                $terms[] = $this->row($template, $change);
            } else {
                $others[] = $this->row($template, $change);
            }
        }

        return ['terms' => $terms, 'values' => $others];
    }

    /** @return array<string, mixed> */
    private function row(StoredTemplate $template, Change $change): array
    {
        $previous = array_map(fn (string $value, int $d) => [
            'name' => $template->documents[$d]['name'],
            'date' => $template->documents[$d]['date'],
            'value' => $value,
            'same' => in_array($d, $change->sameAs, true),
            'latest' => $d === $change->latest,
        ], $change->previous, array_keys($change->previous));
        usort($previous, fn (array $a, array $b) => [$b['latest'], $b['date'] ?? ''] <=> [$a['latest'], $a['date'] ?? '']);

        return [
            'field' => $change->field,
            'label' => $change->label ?? 'Other value',
            'value' => $change->new,
            'status' => match (true) {
                $change->matchesLatest !== null => $change->matchesLatest ? self::SAME : self::DIFFERENT,
                $change->status === Change::SAME_AS_ALL => self::SAME,
                $change->status === Change::NEW => self::DIFFERENT,
                default => self::UNKNOWN,
            },
            'previous' => $previous,
        ];
    }
}
