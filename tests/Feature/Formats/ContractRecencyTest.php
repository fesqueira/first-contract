<?php

use App\Services\Formats\ContractRecency;
use App\Services\Formats\RecencyRank;
use Tests\Support\ContractFixture;
use Tests\Support\ContractPipeline;

function datedContract(string $intro, string $start, string $end, string $name)
{
    return ContractFixture::read([
        'SUBCONTRACT AGREEMENT',
        $intro,
        'ARTICLE 1. TIME',
        ['runs' => ['1.1 Subcontractor shall commence the Work on ', $start, ' and shall achieve Substantial Completion of the Work no later than ', $end, '.']],
    ], $name);
}

it('uses the latest date written in each contract when there is no effective date', function () {
    $rank = (new ContractRecency)->rank(ContractPipeline::formats([
        datedContract('Between Northgate and Gulfstream.', 'April 20, 2026', 'January 15, 2027', 'a.docx'),
        datedContract('Between Northgate and Palmetto.', 'June 1, 2026', 'October 30, 2026', 'b.docx'),
    ]));

    expect($rank->source)->toBe(RecencyRank::LATEST_DATE)
        ->and($rank->dates)->toBe(['2027-01-15', '2026-10-30'])
        ->and($rank->latest())->toBe(0);
});

it('says when the two most recent contracts carry the same date', function () {
    $intro = fn (string $date) => ['runs' => ['This Subcontract is entered into as of ', $date, ' (the “Effective Date”) by and between Northgate Builders, Inc. and the Subcontractor.']];
    $contract = fn (string $date, string $start, string $name) => ContractFixture::read([
        'SUBCONTRACT AGREEMENT', $intro($date), 'ARTICLE 1. TIME',
        ['runs' => ['1.1 Subcontractor shall commence the Work on ', $start, '.']],
    ], $name);

    $rank = (new ContractRecency)->rank(ContractPipeline::formats([
        $contract('March 9, 2026', 'April 20, 2026', 'a.docx'),
        $contract('May 11, 2026', 'June 1, 2026', 'b.docx'),
        $contract('May 11, 2026', 'June 8, 2026', 'c.docx'),
    ]));

    expect($rank->source)->toBe(RecencyRank::EFFECTIVE_DATE)
        ->and($rank->order)->toBe([1, 2, 0])
        ->and($rank->tied)->toBeTrue();
});

it('cannot tell without dates', function () {
    $rank = (new ContractRecency)->rank(ContractPipeline::formats([
        ContractFixture::read(['SUBCONTRACT AGREEMENT', 'Between Northgate and Gulfstream Mechanical.'], 'a.docx'),
        ContractFixture::read(['SUBCONTRACT AGREEMENT', 'Between Northgate and Palmetto Drywall.'], 'b.docx'),
    ]));

    expect($rank)->toBeNull();
});
