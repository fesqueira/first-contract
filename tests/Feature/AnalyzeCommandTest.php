<?php

use Tests\Support\DocxBuilder;

it('analyses the samples from the command line', function () {
    $this->artisan('docx:analyze --rules')
        ->expectsOutputToContain('TEMPLATE · suggested name “Subcontract Agreement” · 3 contracts')
        ->expectsOutputToContain('Reference (most recent, by effective date): [1]')
        ->expectsOutputToContain('money:words:title:cents')
        ->expectsOutputToContain('← written from F4')
        ->expectsOutputToContain('No contradictions in the files.')
        ->expectsOutputToContain('All 3 contracts use the same wording.')
        ->expectsOutputToContain('uses five percent (5%)')
        ->assertSuccessful();
});

it('needs at least two files', function () {
    $this->artisan('docx:analyze subcontract-palmetto-drywall.docx --rules')
        ->expectsOutputToContain('at least two of your contracts')
        ->assertFailed();
});

it('reports unreadable files', function () {
    $this->artisan('docx:analyze subcontract-palmetto-drywall.docx '.DocxBuilder::make(['word/document.xml' => '<broken']))
        ->expectsOutputToContain('is damaged')
        ->assertFailed();
});
