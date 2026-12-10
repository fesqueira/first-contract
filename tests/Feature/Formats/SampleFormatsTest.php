<?php

/*
 * T15 specification on the three sample contracts, and the Bayside contract from the brief.
 *
 * API under test
 *   (new FieldFormatter)->format(FieldMapping): FormattedSet
 *   FormattedField->kind / values (TypedValue per document) / slots (occurrence + format) / variantOf
 *   (new FillPlanner)->plan(FormattedSet, [field id => TypedValue]): FillPlan (fills + problems)
 *   (new ChangeReport)->compare(FormattedSet, [field id => TypedValue]): list<Change>
 *   (new DivergenceChecker)->check(FormattedSet): list<Divergence>
 *
 * Rules (decided 2026-12-09)
 *   1. Values are stored by meaning: dates as Y-m-d, money as whole cents, percentages as numbers.
 *   2. Each place keeps the format proven on every file (it writes every file's text exactly).
 *   3. A field is another spelling of a field only when their values are equal in every file; two fields
 *      whose catalog codes are both of that kind (effective date, start date) are never linked.
 *   4. Words come from our own converter. Nothing here involves the AI.
 *   5. Every written text is read back and must mean the value entered; every value entered is compared
 *      with the earlier contracts for confirmation; contradictions inside uploaded files are flagged.
 *   6. The most recent contract (by its effective date) is the reference for values that differ, never the
 *      majority: retainage 10%, 5%, 10% → the May contract's 5%.
 */

use App\Services\Contracts\SampleContracts;
use App\Services\Docx\DocxReader;
use App\Services\Formats\Change;
use App\Services\Formats\ChangeReport;
use App\Services\Formats\ContractRecency;
use App\Services\Formats\DivergenceChecker;
use App\Services\Formats\FillPlanner;
use App\Services\Formats\FormattedSet;
use App\Services\Formats\InputParser;
use App\Services\Formats\LatestValues;
use App\Services\Formats\RecencyRank;
use App\Services\Formats\TypedValue;
use App\Services\Formats\ValueKind;
use Tests\Support\ContractPipeline;

beforeEach(function () {
    $samples = app(SampleContracts::class);
    $this->set = ContractPipeline::formats(array_map(fn (string $name) => app(DocxReader::class)->read($samples->path($name)), $samples->names()));
});

/** The Bayside facts from the brief, plus the values Renee confirms, as she would type them. */
function baysideValues(FormattedSet $set, array $overrides = []): array
{
    $typed = [
        'scope_contract_number' => 'NB-2026-047-SC-006', 'project_name' => 'Lakewood Elementary School Addition',
        'scope_name' => 'Concrete Work', 'contract_effective_date' => 'July 1, 2026', 'selling_company_name' => 'Bayside Concrete Co.',
        'selling_company_issuing_office_address' => '5100 Gandy Blvd, Tampa, FL 33611', 'project_number' => 'NB-2026-047',
        'project_location_address' => '8800 Lakewood Ranch Road, Sarasota, FL 34240', 'project_owner_name' => 'Coastal County School Board',
        'selling_company_license_number' => 'CGC1533310', 'scope_amount' => '$638,000', 'project_estimated_start_date' => 'July 13, 2026',
        'project_estimated_end_date' => '11/20/2026', 'scope_retainage_percent' => '10', 'selling_company_default_signer_name' => 'Luis Ferreira',
        'selling_company_default_signer_title' => 'Owner', 'scope_description' => 'Concrete foundations and slab on grade.',
        ...$overrides,
    ];
    $values = [];
    foreach ($set->primaries() as $field) {
        $input = $typed[$field->mapped->code] ?? $field->mapped->field->values[0];
        $values[$field->id()] = (new InputParser)->parse($field->kind, $input);
    }

    return $values;
}

it('stores dates, amounts and percentages by meaning', function () {
    expect($this->set->forCode('contract_effective_date')->kind)->toBe(ValueKind::Date)
        ->and(array_map(fn ($v) => $v->value, $this->set->forCode('contract_effective_date')->values))->toBe(['2026-03-09', '2026-05-11', '2026-03-02'])
        ->and(array_map(fn ($v) => $v->value, $this->set->forCode('scope_amount')->values))->toBe(['95620000', '41275000', '128450000'])
        ->and(array_map(fn ($v) => $v->value, $this->set->forCode('scope_retainage_percent')->values))->toBe(['10', '5', '10'])
        ->and($this->set->forCode('selling_company_name')->kind)->toBe(ValueKind::Text);
});

it('keeps the format proven for each place', function () {
    $formats = fn (string $code) => array_map(fn ($slot) => $slot->format->name(), $this->set->forCode($code)->slots);

    expect($formats('contract_effective_date'))->toBe(['date:F j, Y'])
        ->and($formats('scope_amount'))->toBe(['money:figures:cents'])
        ->and($formats('scope_retainage_percent'))->toBe(['percent:words_figures:lower'])
        ->and($formats('selling_company_name'))->toBe(['text:as_written', 'text:as_written', 'text:capitals', 'text:as_written'])
        ->and($formats('buying_company_name'))->toBe(['text:capitals', 'text:as_written', 'text:as_written', 'text:capitals']);
});

it('links the signature dates to the effective date and the amount in words to the figures, nothing else', function () {
    $effective = $this->set->forCode('contract_effective_date')->id();
    $amount = $this->set->forCode('scope_amount')->id();
    $variants = array_map(fn ($f) => [$f->id(), $f->variantOf], array_filter($this->set->fields, fn ($f) => $f->variantOf !== null));

    expect(array_values($variants))->toBe([['F11', $amount], ['F17', $effective]])
        ->and($this->set->variantsOf($effective)[0]->slots[0]->format->name())->toBe('date:m/d/Y')
        ->and($this->set->forCode('project_estimated_start_date')->variantOf)->toBeNull()
        ->and(count($this->set->primaries()))->toBe(count($this->set->fields) - 2);
});

it('finds no contradictions in the samples', function () {
    expect((new DivergenceChecker)->check($this->set))->toBe([]);
});

it('writes the Bayside values in every place, in each place’s format', function () {
    $plan = (new FillPlanner)->plan($this->set, baysideValues($this->set));
    $texts = fn (string $id) => array_map(fn ($fill) => $fill->text, array_values(array_filter($plan->fills, fn ($fill) => $fill->field === $id)));

    expect($plan->ok())->toBeTrue()
        ->and(count($plan->fills))->toBe(37)
        ->and($texts('F12'))->toBe(['$638,000.00'])
        ->and($texts('F11'))->toBe(['Six Hundred Thirty-Eight Thousand and 00/100 Dollars'])
        ->and($texts('F4'))->toBe(['July 1, 2026'])
        ->and($texts('F17'))->toBe(['07/01/2026', '07/01/2026'])
        ->and($texts('F14'))->toBe(['November 20, 2026'])
        ->and($texts('F15'))->toBe(['ten percent (10%)'])
        ->and($texts('F5'))->toBe(['Bayside Concrete Co.', 'Bayside Concrete Co.', 'BAYSIDE CONCRETE CO.', 'Bayside Concrete Co.']);
});

it('refuses values that cannot be written or are missing, and writes nothing for them', function () {
    $values = baysideValues($this->set);
    $values['F15'] = TypedValue::percent('12.5');
    $values['F4'] = TypedValue::money(100);
    unset($values['F13']);

    $plan = (new FillPlanner)->plan($this->set, $values);

    expect($plan->ok())->toBeFalse()
        ->and($plan->problems)->toBe([
            'Effective Date: expected a date, got a money.',
            'Start Date: no value.',
            'Retainage: “12.5” cannot be written as percent:words_figures:lower.',
        ])
        ->and(array_filter($plan->fills, fn ($fill) => in_array($fill->field, ['F4', 'F17', 'F13', 'F15'], true)))->toBe([]);
});

it('compares every value entered with the earlier contracts', function () {
    $changes = collect((new ChangeReport)->compare($this->set, baysideValues($this->set)))->keyBy('field');

    expect($changes['F2']->status)->toBe(Change::SAME_AS_SOME)
        ->and($changes['F2']->sameAs)->toBe([1])
        ->and($changes['F12']->status)->toBe(Change::NEW)
        ->and($changes['F12']->previous)->toBe(['$956,200.00', '$412,750.00', '$1,284,500.00'])
        ->and($changes['F12']->new)->toBe('$638,000.00')
        ->and($changes['F15']->status)->toBe(Change::SAME_AS_SOME)
        ->and($changes['F15']->sameAs)->toBe([0, 2])
        ->and($changes['C1']->status)->toBe(Change::SAME_AS_ALL)
        ->and($changes['C1']->new)->toBe('Northgate Builders, Inc.')
        ->and($changes->has('F17'))->toBeFalse();
});

it('takes the May contract as the most recent, by effective date', function () {
    $rank = (new ContractRecency)->rank($this->set);

    expect($rank->latest())->toBe(1)
        ->and($rank->order)->toBe([1, 0, 2])
        ->and($rank->source)->toBe(RecencyRank::EFFECTIVE_DATE)
        ->and($rank->tied)->toBeFalse();
});

it('suggests the most recent contract’s retainage, not the majority', function () {
    expect((new LatestValues)->of($this->set)['F15']->value)->toBe('5');
});

it('flags a value that differs from the most recent contract even when older ones agree', function () {
    $changes = collect((new ChangeReport)->compare($this->set, baysideValues($this->set)))->keyBy('field');

    expect($changes['F15']->latest)->toBe(1)
        ->and($changes['F15']->latestValue)->toBe('five percent (5%)')
        ->and($changes['F15']->matchesLatest)->toBeFalse()
        ->and($changes['F2']->matchesLatest)->toBeTrue()
        ->and($changes['C1']->matchesLatest)->toBeTrue();
});
