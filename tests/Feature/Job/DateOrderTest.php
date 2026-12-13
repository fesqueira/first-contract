<?php

/*
 * The dates of a contract: DateOrder compares them and reports facts, DateOrderMessages words them, and
 * check 3 fails when a date contradicts another or could not be compared. A date that contracts of this
 * kind do not have is not a problem, and the check says what was not compared.
 */

use App\Services\Contracts\SampleContracts;
use App\Services\Job\ContractDate;
use App\Services\Job\DateConflict;
use App\Services\Job\DateOrder;
use App\Services\Job\ValueCheck;
use App\Services\Ready\CheckResult;
use App\Services\Ready\DateOrderCheck;
use App\Services\Templates\StoredTemplate;
use App\Services\Templates\TemplateCreator;
use App\Services\Templates\TemplateHydrator;
use App\Services\Templates\TemplateRepository;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BaysideJob;

beforeEach(function () {
    Storage::fake('local');
    $samples = app(SampleContracts::class);
    $this->template = app(TemplateCreator::class)->create('Subcontracts', array_map(fn (string $n) => ['path' => $samples->path($n), 'name' => $n], $samples->names()), useAi: false);
    $this->raw = app(TemplateRepository::class)->raw($this->template->id);
});

function checkDates(StoredTemplate $template, array $changes): CheckResult
{
    $inputs = BaysideJob::inputs($template, $changes);

    return (new DateOrderCheck)->check($template, (new ValueCheck)->check($template, $inputs)['values'], $inputs);
}

/** The template of contracts that do not have some of the dates. */
function withoutDates(array $raw, ContractDate ...$dates): StoredTemplate
{
    $codes = array_map(fn (ContractDate $d) => $d->value, $dates);
    $raw['fields'] = array_values(array_filter($raw['fields'], fn (array $f) => ! in_array($f['mapped']['code'], $codes, true)));

    return (new TemplateHydrator)->hydrate($raw);
}

it('fails when a date is empty or cannot be read, and names it', function (array $changes, array $problems) {
    $check = checkDates($this->template, $changes);

    expect($check->ok())->toBeFalse()->and($check->passed)->toBe([])->and($check->problems)->toBe($problems);
})->with([
    'no effective date' => [['contract_effective_date' => ''], ['The effective date is empty, so it could not be compared with the other dates. Fill it in on “This job”.']],
    'no start date' => [['project_estimated_start_date' => ' '], ['The start date is empty, so it could not be compared with the other dates. Fill it in on “This job”.']],
    'unreadable completion date' => [['project_estimated_end_date' => 'late November'], ['The completion date “late November” cannot be read as a date, so it could not be compared. Write it like July 13, 2026.']],
    'no start date, and a conflict between the others' => [['project_estimated_start_date' => '', 'contract_effective_date' => 'December 10, 2026'], [
        'The effective date (December 10, 2026) is after the completion date (November 20, 2026): the contract would begin when the work is already finished. Write an earlier effective date.',
        'The start date is empty, so it could not be compared with the other dates. Fill it in on “This job”.',
    ]],
]);

it('does not offer the start date as the limit when the start date is itself wrong', function () {
    $check = checkDates($this->template, ['contract_effective_date' => 'December 10, 2026', 'project_estimated_start_date' => 'December 1, 2026']);

    expect($check->problems)->toBe([
        'The completion date (November 20, 2026) is not after the start date (December 1, 2026). Correct one of the two.',
        'The effective date (December 10, 2026) is after the completion date (November 20, 2026): the contract would begin when the work is already finished. Write an earlier effective date.',
    ]);
});

it('says which dates it compared when they are in order', function () {
    expect(checkDates($this->template, [])->passed)->toBe(['The dates are in order: effective date July 1, 2026; start date July 13, 2026; completion date November 20, 2026.']);
});

it('does not ask for a date that contracts of this kind do not have', function () {
    $noCompletion = checkDates(withoutDates($this->raw, ContractDate::Completion), []);
    $onlyEffective = checkDates(withoutDates($this->raw, ContractDate::Start, ContractDate::Completion), []);

    expect($noCompletion->ok())->toBeTrue()
        ->and($noCompletion->passed)->toBe([
            'The dates are in order: effective date July 1, 2026; start date July 13, 2026.',
            'Contracts made from this template have no completion date, so only the dates above were compared.',
        ])
        ->and($onlyEffective->passed)->toBe(['Contracts made from this template have no start date or completion date: there is nothing to compare.']);
});

it('reports facts, not text: each conflict with the date to correct', function () {
    $inputs = BaysideJob::inputs($this->template, ['contract_effective_date' => 'December 10, 2026', 'project_estimated_start_date' => 'December 1, 2026']);

    $result = (new DateOrder)->compare($this->template, (new ValueCheck)->check($this->template, $inputs)['values'], $inputs);

    expect($result->conflicts)->toBe([DateConflict::CompletedBeforeStart, DateConflict::EffectiveAfterCompletion])
        ->and(array_map(fn (DateConflict $c) => $c->date(), $result->conflicts))->toBe([ContractDate::Completion, ContractDate::Effective])
        ->and($result->ok())->toBeFalse();
});

it('keeps the form’s own short message next to an empty date', function () {
    $inputs = BaysideJob::inputs($this->template, ['project_estimated_start_date' => '']);
    $id = $this->template->fields->forCode('project_estimated_start_date')->id();

    $this->postJson("/templates/{$this->template->id}/check", ['values' => $inputs])->assertOk()->assertJsonPath("fields.{$id}.problem", 'Missing.');
});
