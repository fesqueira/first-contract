<?php

it('maps the samples from the command line', function () {
    $this->artisan('docx:map')
        ->expectsOutputToContain('Mapped by: rules')
        ->expectsOutputToContain('VALUES THAT NEVER CHANGE')
        ->expectsOutputToContain('scope_description')
        ->expectsOutputToContain('No AI key is set')
        ->assertSuccessful();
});

it('needs two documents', function () {
    $this->artisan('docx:map subcontract-palmetto-drywall.docx')
        ->expectsOutputToContain('at least two documents')
        ->assertFailed();
});
