<?php

/*
 * T15 safety net on uploaded files: contradictions inside a contract are flagged before anything
 * is copied from it. Three contracts from one template; the third one has mistakes.
 */

use App\Services\Formats\DivergenceChecker;
use Tests\Support\ContractFixture;
use Tests\Support\ContractPipeline;

function flawedContract(array $v, string $name)
{
    return ContractFixture::read([
        'SUBCONTRACT AGREEMENT',
        ['runs' => ['This Subcontract is entered into as of ', $v['date'], ' (the “Effective Date”) by and between Northgate Builders, Inc. and ', $v['company'], ' (“Subcontractor”).']],
        'ARTICLE 1. CONTRACT SUM',
        ['runs' => ['1.1 Contractor shall pay Subcontractor the sum of ', $v['words'], ' (', $v['figures'], ') (the “Contract Sum”).']],
        'ARTICLE 2. PAYMENT',
        ['runs' => ['2.1 Progress payments shall be made less retainage of ', $v['retainage'], ' of each approved application.']],
        'IN WITNESS WHEREOF, the parties have executed this Subcontract as of the Effective Date.',
        'By: ______________________',
        ['runs' => ['Date: ', $v['signed']]],
        'Title: Authorized Representative',
    ], $name);
}

beforeEach(function () {
    $this->set = ContractPipeline::formats([
        flawedContract(['date' => 'March 9, 2026', 'company' => 'Gulfstream Mechanical Services, Inc.', 'words' => 'Nine Hundred Fifty-Six Thousand Two Hundred and 00/100 Dollars', 'figures' => '$956,200.00', 'retainage' => 'ten percent (10%)', 'signed' => '03/09/2026'], 'gulfstream.docx'),
        flawedContract(['date' => 'May 11, 2026', 'company' => 'Palmetto Drywall & Framing Co.', 'words' => 'Four Hundred Twelve Thousand Seven Hundred Fifty and 00/100 Dollars', 'figures' => '$412,750.00', 'retainage' => 'five percent (5%)', 'signed' => '05/11/2026'], 'palmetto.docx'),
        flawedContract(['date' => 'March 2, 2026', 'company' => 'Summit Ridge Electric, LLC', 'words' => 'One Million Two Hundred Eighty-Four Thousand Five Hundred and 00/100 Dollars', 'figures' => '$1,248,500.00', 'retainage' => 'ten percent (5%)', 'signed' => '03/03/2026'], 'summit.docx'),
    ]);
    $this->divergences = (new DivergenceChecker)->check($this->set);
});

it('flags a percentage whose words and figures disagree', function () {
    $found = array_values(array_filter($this->divergences, fn ($d) => str_contains($d->message, 'the words say')));

    expect($found)->toHaveCount(1)
        ->and([$found[0]->document, $found[0]->severity])->toBe([2, 'error'])
        ->and($found[0]->message)->toBe('“ten percent (5%)”: the words say 10%, the figures 5%.');
});

it('flags an amount in words that does not match its figures', function () {
    $found = array_values(array_filter($this->divergences, fn ($d) => str_contains($d->message, 'amount in words')));

    expect($found)->toHaveCount(1)
        ->and([$found[0]->document, $found[0]->severity])->toBe([2, 'error'])
        ->and($found[0]->message)->toContain('($1,248,500.00)');
});

it('asks for a look when two values that always match differ in one contract', function () {
    $found = array_values(array_filter($this->divergences, fn ($d) => $d->severity === 'check'));

    expect($found)->toHaveCount(1)
        ->and($found[0]->document)->toBe(2)
        ->and($found[0]->message)->toContain('Effective Date (March 2, 2026)')
        ->and($found[0]->message)->toContain('(03/03/2026)');
});

it('does not link spellings that disagree in any file', function () {
    expect(array_filter($this->set->fields, fn ($f) => $f->variantOf !== null))->toBe([])
        ->and($this->divergences)->toHaveCount(3);
});
