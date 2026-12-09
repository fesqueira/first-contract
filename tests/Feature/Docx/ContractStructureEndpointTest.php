<?php

use App\Services\Contracts\SampleContracts;
use Tests\Support\DocxBuilder;

it('returns the structure of a sample contract as JSON', function () {
    $this->getJson('/contracts/subcontract-summit-ridge-electric.docx/structure')
        ->assertOk()
        ->assertJsonPath('name', 'subcontract-summit-ridge-electric.docx')
        ->assertJsonPath('stories.0.type', 'body')
        ->assertJsonPath('stories.0.paragraphs.2.runs.1.nodePath', '/w:document/w:body/w:p[3]/w:r[2]')
        ->assertJsonPath('stories.1.type', 'header')
        ->assertJsonPath('stories.2.paragraphs.0.runs.1.field', 'PAGE')
        ->assertJsonPath('sections.0.headers.0.part', 'word/header1.xml');
});

it('returns 404 for a file that is not a sample', function () {
    $this->getJson('/contracts/missing.docx/structure')->assertNotFound();
});

it('explains why a file cannot be read', function () {
    $dir = sys_get_temp_dir().'/samples-'.uniqid();
    mkdir($dir);
    file_put_contents($dir.'/broken.docx', 'not a zip');
    config(['contracts.samples_path' => $dir]);
    app()->forgetInstance(SampleContracts::class);

    $this->getJson('/contracts/broken.docx/structure')
        ->assertUnprocessable()
        ->assertJson(['message' => '“broken.docx” is not a Word document (.docx).']);
});

it('prints a document from the command line', function () {
    $this->artisan('docx:read subcontract-palmetto-drywall.docx')
        ->expectsOutputToContain('HEADER · word/header1.xml · 2 paragraphs')
        ->expectsOutputToContain('Section 0 · footer default → word/footer1.xml')
        ->assertSuccessful();
});

it('reads any .docx path from the command line and reports unreadable files', function () {
    $this->artisan('docx:read '.DocxBuilder::withBody('<w:p><w:r><w:t>Hello</w:t></w:r></w:p>'))
        ->expectsOutputToContain('"Hello"')
        ->assertSuccessful();

    $this->artisan('docx:read /nonexistent.docx')
        ->expectsOutputToContain('could not be opened')
        ->assertFailed();
});
