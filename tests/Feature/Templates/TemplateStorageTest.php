<?php

/*
 * T19: a named template is saved and used again and again. One JSON file per template in
 * storage/app/private/templates/{id}/template.json, with copies of the uploaded files next to it.
 */

use App\Services\Contracts\SampleContracts;
use App\Services\Formats\FillPlanner;
use App\Services\Formats\FormattedSet;
use App\Services\Templates\TemplateCreator;
use App\Services\Templates\TemplateRepository;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $samples = app(SampleContracts::class);
    $this->files = array_map(fn (string $name) => ['path' => $samples->path($name), 'name' => $name], $samples->names());
});

/** The fills for the base contract's own values, as comparable arrays. */
function fills(FormattedSet $set, int $base): array
{
    $values = [];
    foreach ($set->primaries() as $field) {
        $values[$field->id()] = $field->values[$base];
    }
    $plan = (new FillPlanner)->plan($set, $values);

    return array_map(fn ($fill) => [$fill->field, $fill->text, $fill->format, $fill->occurrence->locations[$base]->paragraph, $fill->occurrence->locations[$base]->start], $plan->fills);
}

it('saves a named template with copies of its files', function () {
    $template = app(TemplateCreator::class)->create('Subcontracts', $this->files, useAi: false);

    expect($template->id)->toMatch('/^[a-z0-9]{26}$/')
        ->and($template->name)->toBe('Subcontracts')
        ->and($template->base)->toBe(1)
        ->and($template->documents[1])->toBe(['name' => 'subcontract-palmetto-drywall.docx', 'file' => 'sources/1-subcontract-palmetto-drywall.docx', 'date' => '2026-05-11']);

    Storage::disk('local')->assertExists('templates/'.$template->id.'/template.json');
    Storage::disk('local')->assertExists('templates/'.$template->id.'/sources/1-subcontract-palmetto-drywall.docx');
});

it('suggests the contract title when no name is given', function () {
    expect(app(TemplateCreator::class)->create('  ', $this->files, useAi: false)->name)->toBe('Subcontract Agreement');
});

it('reads a saved template back exactly as it was analysed', function () {
    $saved = app(TemplateCreator::class)->create('Subcontracts', $this->files, useAi: false);
    $found = app(TemplateRepository::class)->find($saved->id);

    expect($found)->toEqual($saved)
        ->and(fills($found->fields, 1))->toBe(fills($saved->fields, 1))
        ->and(count(fills($found->fields, 1)))->toBeGreaterThan(30)
        ->and($found->deviations[0]->code)->toBe('scope_retainage_percent')
        ->and($found->deviations[0]->suggestion->value)->toBe('5');
});

it('keeps the approved text of the reference contract, with each field as a placeholder', function () {
    $template = app(TemplateCreator::class)->create('Subcontracts', $this->files, useAi: false);
    $text = implode("\n", array_column($template->text, 'text'));
    $amount = $template->fields->forCode('scope_amount')->id();

    expect($text)->toContain('{{'.$amount.'}}')
        ->and($text)->not->toContain('Palmetto Drywall')
        ->and($text)->toContain('SUBCONTRACT AGREEMENT');
});

it('lists templates newest first and finds nothing for an unknown id', function () {
    $this->travelTo(now()->subDay());
    app(TemplateCreator::class)->create('Older', $this->files, useAi: false);
    $this->travelBack();
    app(TemplateCreator::class)->create('Newer', $this->files, useAi: false);

    $repository = app(TemplateRepository::class);
    expect(array_column($repository->all(), 'name'))->toBe(['Newer', 'Older'])
        ->and($repository->all()[0]['documents'])->toBe(3)
        ->and($repository->find('01jzzzzzzzzzzzzzzzzzzzzzzz'))->toBeNull()
        ->and($repository->find('../../etc/passwd'))->toBeNull();
});

it('creates a template from uploaded files over HTTP', function () {
    $uploads = array_map(fn (array $file) => new UploadedFile($file['path'], $file['name'], test: true), $this->files);

    $response = $this->postJson('/templates', ['name' => 'Subcontracts', 'files' => $uploads])
        ->assertCreated()
        ->assertJsonPath('name', 'Subcontracts')
        ->assertJsonPath('base', 1)
        ->assertJsonPath('deviations.0.code', 'scope_retainage_percent')
        ->assertJsonPath('documents.0.file', 'sources/0-subcontract-gulfstream-mechanical.docx');

    $id = $response->json('id');
    $this->getJson('/templates')->assertOk()->assertJsonPath('0.id', $id)->assertJsonPath('0.name', 'Subcontracts');
    $this->getJson('/templates/'.$id)->assertOk()->assertJsonPath('id', $id);
});

it('creates a template from the sample contracts over HTTP', function () {
    $this->postJson('/templates', ['samples' => true])
        ->assertCreated()
        ->assertJsonPath('name', 'Subcontract Agreement')
        ->assertJsonCount(3, 'documents');
});

it('asks for at least two contracts', function () {
    $one = new UploadedFile($this->files[0]['path'], $this->files[0]['name'], test: true);

    $this->postJson('/templates', ['files' => [$one]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['files' => 'at least two of your contracts']);
    $this->postJson('/templates', [])->assertUnprocessable()->assertJsonValidationErrors('files');
});

it('returns 404 for an unknown template', function () {
    $this->getJson('/templates/01jzzzzzzzzzzzzzzzzzzzzzzz')->assertNotFound();
});

it('renames a template', function () {
    $template = app(TemplateCreator::class)->create('Subcontracts', $this->files, useAi: false);

    $this->patchJson('/templates/'.$template->id, ['name' => '  Northgate subcontracts '])
        ->assertOk()
        ->assertJsonPath('name', 'Northgate subcontracts');
    expect(app(TemplateRepository::class)->find($template->id)->name)->toBe('Northgate subcontracts');
    $this->patchJson('/templates/'.$template->id, ['name' => ''])->assertUnprocessable();
    $this->patchJson('/templates/01jzzzzzzzzzzzzzzzzzzzzzzz', ['name' => 'X'])->assertNotFound();
});

it('deletes a template and its files', function () {
    $template = app(TemplateCreator::class)->create('Subcontracts', $this->files, useAi: false);

    $this->deleteJson('/templates/'.$template->id)->assertNoContent();
    Storage::disk('local')->assertMissing('templates/'.$template->id.'/template.json');
    Storage::disk('local')->assertMissing('templates/'.$template->id.'/sources/1-subcontract-palmetto-drywall.docx');
    $this->deleteJson('/templates/'.$template->id)->assertNotFound();
});

it('explains which uploaded file cannot be read, and saves nothing', function () {
    $broken = UploadedFile::fake()->createWithContent('broken.docx', 'not a word file');
    $good = new UploadedFile($this->files[0]['path'], $this->files[0]['name'], test: true);

    $this->postJson('/templates', ['files' => [$good, $broken]])
        ->assertUnprocessable()
        ->assertJson(['message' => '“broken.docx” is not a Word document (.docx).']);
    expect(Storage::disk('local')->allFiles())->toBe([]);
});
