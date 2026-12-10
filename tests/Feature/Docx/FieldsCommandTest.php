<?php

use Tests\Support\DocxBuilder;

it('lists the fields of the samples from the command line', function () {
    $this->artisan('docx:fields')
        ->expectsOutputToContain('Gulfstream Mechanical Services, Inc.')
        ->expectsOutputToContain('in capitals')
        ->expectsOutputToContain('(part of the run)')
        ->expectsOutputToContain('18 fields in 29 places')
        ->assertSuccessful();
});

it('needs two documents and reports unreadable files', function () {
    $this->artisan('docx:fields subcontract-palmetto-drywall.docx')
        ->expectsOutputToContain('at least two documents')
        ->assertFailed();

    $this->artisan('docx:fields subcontract-palmetto-drywall.docx '.DocxBuilder::make(['word/document.xml' => '<broken']))
        ->expectsOutputToContain('is damaged')
        ->assertFailed();
});
