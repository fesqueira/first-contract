<?php

/*
 * T16 specification: business values the contracts disagree on need a decision and are never inherited.
 *
 *   app(DeviationDetector::class)->detect(FormattedSet): list<Deviation>
 *   (new DecisionCheck)->problems(deviations, decisions, values): list<string>
 *
 * Rules
 *   1. A field whose catalog role is "term" (retainage) and whose value differs between contracts is a deviation.
 *   2. A value that differs but has no catalog code is a deviation too: nobody knows what it is yet.
 *   3. Party, project and job values (new or reused per contract) and values equal in every contract are not.
 *   4. The suggestion is the most recent contract's value (never the majority); it is not a decision.
 *   5. The contract is blocked until each deviation has an explicit decision, and the value used must be the one decided.
 */

use App\Services\Contracts\SampleContracts;
use App\Services\Deviations\DecisionCheck;
use App\Services\Deviations\DeviationDetector;
use App\Services\Docx\DocxReader;
use App\Services\Formats\TypedValue;
use App\Services\Mapping\Catalog;
use Tests\Support\ContractFixture;
use Tests\Support\ContractPipeline;

beforeEach(function () {
    $samples = app(SampleContracts::class);
    $this->set = ContractPipeline::formats(array_map(fn (string $name) => app(DocxReader::class)->read($samples->path($name)), $samples->names()));
    $this->deviations = app(DeviationDetector::class)->detect($this->set);
});

it('finds the retainage as the only deviation in the samples', function () {
    expect($this->deviations)->toHaveCount(1)
        ->and($this->deviations[0]->code)->toBe('scope_retainage_percent')
        ->and($this->deviations[0]->values)->toBe(['ten percent (10%)', 'five percent (5%)', 'ten percent (10%)'])
        ->and($this->deviations[0]->dates)->toBe(['2026-03-09', '2026-05-11', '2026-03-02']);
});

it('suggests the most recent contract’s value, not the majority', function () {
    expect($this->deviations[0]->suggestedFrom)->toBe(1)
        ->and($this->deviations[0]->suggestion->value)->toBe('5')
        ->and($this->deviations[0]->reason)->toBe('Retainage is not the same in all your contracts: choose the value for this contract. The most recent contract (subcontract-palmetto-drywall.docx) uses five percent (5%).');
});

it('blocks the contract until the retainage is decided', function () {
    $check = new DecisionCheck;
    $five = TypedValue::percent('5');
    $ten = TypedValue::percent('10');

    expect($check->problems($this->deviations, [], ['F15' => $five]))->toBe(['Retainage needs a decision.'])
        ->and($check->problems($this->deviations, ['F15' => $five], ['F15' => $five]))->toBe([])
        ->and($check->problems($this->deviations, ['F15' => $ten], ['F15' => $ten]))->toBe([])
        ->and($check->problems($this->deviations, ['F15' => $five], ['F15' => $ten]))->toBe(['Retainage: the value in the contract is not the one decided.'])
        ->and($check->problems($this->deviations, ['F15' => $five], []))->toBe(['Retainage: the value in the contract is not the one decided.']);
});

it('treats a differing value with no catalog code as a deviation, with no suggestion when dates are missing', function () {
    $contract = fn (string $terms, string $name) => ContractFixture::read([
        'SUBCONTRACT AGREEMENT',
        ['runs' => ['Payment is due ', $terms, ' after each approved application.']],
    ], $name);

    $deviations = app(DeviationDetector::class)->detect(ContractPipeline::formats([$contract('Net 30', 'a.docx'), $contract('Net 45', 'b.docx')]));

    expect($deviations)->toHaveCount(1)
        ->and($deviations[0]->code)->toBeNull()
        ->and($deviations[0]->values)->toBe(['Net 30', 'Net 45'])
        ->and($deviations[0]->suggestion)->toBeNull()
        ->and($deviations[0]->reason)->toBe('This value differs between your contracts and is not a known field: choose the value for this contract.');
});

it('gives every catalog field a role', function () {
    foreach (app(Catalog::class)->all() as $field) {
        expect($field->role)->toBeIn(['company', 'party', 'project', 'job', 'term'], "{$field->code} has no role");
    }
});
