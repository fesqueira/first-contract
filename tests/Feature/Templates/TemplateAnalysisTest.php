<?php

/*
 * Templates are made by the person, not guessed: she clicks "Create a template", uploads her contracts of
 * one kind and names it. The product does not split an upload into kinds of contract; it only warns about
 * a file that does not look like the others, so she can remove it.
 */

use App\Services\Contracts\SampleContracts;
use App\Services\Docx\Data\DocxDocument;
use App\Services\Docx\DocxReader;
use App\Services\Templates\ContractAnalyzer;
use App\Services\Templates\OddFileCheck;
use Tests\Support\DocxBuilder;

function samples(): array
{
    $samples = app(SampleContracts::class);

    return array_map(fn (string $name) => app(DocxReader::class)->read($samples->path($name)), $samples->names());
}

function purchaseOrder(): DocxDocument
{
    $lines = [
        'PURCHASE ORDER', 'PO Number: 2026-0412', 'Vendor: Gulf Coast Supply LLC', 'Ship to: 1200 Harbor Drive, Tampa, FL 33602',
        'Item 1: 40 bags of Portland cement, type I/II', 'Item 2: 12 rolls of 6 mil vapor barrier', 'Delivery within ten business days.',
        'Payment net 30 from invoice.', 'Authorized by the purchasing department.',
    ];
    $body = implode('', array_map(fn (string $line) => '<w:p><w:r><w:t xml:space="preserve">'.$line.'</w:t></w:r></w:p>', $lines));

    return app(DocxReader::class)->read(DocxBuilder::withBody($body), 'purchase-order.docx');
}

it('finds no odd file among the three subcontracts', function () {
    expect((new OddFileCheck)->check(samples()))->toBe([]);
});

it('warns about a file that does not look like the others', function () {
    $odd = (new OddFileCheck)->check([...samples(), purchaseOrder()]);

    expect($odd)->toHaveCount(1)
        ->and($odd[0]->document)->toBe(3)
        ->and($odd[0]->name)->toBe('purchase-order.docx')
        ->and($odd[0]->similarity)->toBeLessThan(OddFileCheck::THRESHOLD);
});

it('keeps every uploaded file in the one template: nothing is split off on its own', function () {
    $analysis = app(ContractAnalyzer::class)->analyse([...samples(), purchaseOrder()], useAi: false);

    expect($analysis->documents)->toHaveCount(4)
        ->and($analysis->oddFiles)->toHaveCount(1);
});

it('analyses the samples as one template, with the May contract as its reference', function () {
    $analysis = app(ContractAnalyzer::class)->analyse(samples(), useAi: false);

    expect($analysis->base())->toBe(1)
        ->and($analysis->documents[1]->name)->toBe('subcontract-palmetto-drywall.docx')
        ->and($analysis->suggestedName())->toBe('Subcontract Agreement')
        ->and($analysis->oddFiles)->toBe([])
        ->and($analysis->deviations)->toHaveCount(1);
});

it('needs at least two contracts', function () {
    app(ContractAnalyzer::class)->analyse([samples()[0]], useAi: false);
})->throws(InvalidArgumentException::class, 'at least two of your contracts');
