<?php

use Tests\Support\DocxBuilder;

it('aligns the samples from the command line', function () {
    $this->artisan('docx:align')
        ->expectsOutputToContain('BODY · SIGNATURES')
        ->expectsOutputToContain('wording_differs  1 rows')
        ->expectsOutputToContain('only_in_some     0 rows')
        ->assertSuccessful();
});

it('can show a single status', function () {
    $this->artisan('docx:align --only=wording_differs')
        ->expectsOutputToContain('Heating, ventilation')
        ->doesntExpectOutputToContain('SUBCONTRACT AGREEMENT')
        ->assertSuccessful();
});

it('needs two documents and reports unreadable files', function () {
    $this->artisan('docx:align subcontract-palmetto-drywall.docx')
        ->expectsOutputToContain('at least two documents')
        ->assertFailed();

    $this->artisan('docx:align subcontract-palmetto-drywall.docx '.DocxBuilder::make(['word/document.xml' => '<broken']))
        ->expectsOutputToContain('is damaged')
        ->assertFailed();
});
