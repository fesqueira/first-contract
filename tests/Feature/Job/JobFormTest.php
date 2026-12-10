<?php

/*
 * T23 specification: screen 3, "This job".
 *
 *   GET  /templates/{id}/form     the fields to fill, grouped in plain words, and Northgate's fixed details
 *   POST /templates/{id}/extract  Renee's notes read into the form by the AI, each value checked against the notes
 *   POST /templates/{id}/check    what she typed, read and shown the way the contract will write it
 *
 * Rules
 *   1. The AI only copies (D5): a value must be in the notes word for word; only the scope's title may be
 *      made from the notes, and it is marked as a suggestion to check. Anything else is dropped.
 *   2. Project details come from the most recent contract for the same project, with their source.
 *      The subcontractor, money and dates are never carried over (D9).
 *   3. A value written in two ways is asked once; the form shows every way it will be written.
 */

use App\Services\Contracts\SampleContracts;
use App\Services\Mapping\OpenAiClient;
use App\Services\Templates\StoredTemplate;
use App\Services\Templates\TemplateCreator;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

const BAYSIDE_NOTES = 'Bayside Concrete Co. for the Lakewood Elementary School Addition project. Scope: concrete foundations and slab on grade. Contract sum: $638,000. Start: July 13, 2026. Completion: November 20, 2026. Signer: Luis Ferreira, Owner. Address: 5100 Gandy Blvd, Tampa, FL 33611. License: CGC1533310.';

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(new DateTimeImmutable('2026-12-10 14:00:00'));
    $samples = app(SampleContracts::class);
    $this->template = app(TemplateCreator::class)->create('Subcontracts', array_map(fn (string $n) => ['path' => $samples->path($n), 'name' => $n], $samples->names()), useAi: false);
    $this->id = fn (string $code) => $this->template->fields->forCode($code)->id();
});

function readNotes(StoredTemplate $template, array $answer): void
{
    app()->bind(OpenAiClient::class, fn () => new OpenAiClient(app(HttpFactory::class), 'test-key'));
    Http::preventStrayRequests();
    Http::fake(['api.openai.com/*' => Http::response(['choices' => [['message' => ['content' => json_encode(['values' => $answer]), 'refusal' => null]]]])]);
}

it('groups the fields in plain words and asks each value once', function () {
    $form = $this->getJson("/templates/{$this->template->id}/form")->assertOk()->json();
    $codes = fn (string $group) => array_column(collect($form['groups'])->firstWhere('id', $group)['fields'], 'code');

    expect(array_column($form['groups'], 'title'))->toBe(['Subcontractor', 'Project', 'The work', 'Money and dates', 'Signer'])
        ->and($codes('subcontractor'))->toBe(['selling_company_name', 'selling_company_issuing_office_address', 'selling_company_license_number'])
        ->and($codes('project'))->toBe(['project_name', 'project_number', 'project_location_address', 'project_owner_name'])
        ->and($codes('work'))->toBe(['scope_name', 'scope_description', 'scope_contract_number'])
        ->and($codes('money'))->toBe(['project_estimated_start_date', 'project_estimated_end_date', 'scope_amount', 'contract_effective_date', 'scope_retainage_percent'])
        ->and($codes('signer'))->toBe(['selling_company_default_signer_name', 'selling_company_default_signer_title'])
        ->and(json_encode($form))->not->toContain('scope_amount_in_words')
        ->and($form['initial'])->toBe([($this->id)('contract_effective_date') => ['text' => 'December 10, 2026', 'source' => 'today']])
        ->and($form['can_read_notes'])->toBeFalse()
        ->and(collect($form['groups'])->pluck('fields')->flatten(1)->firstWhere('code', 'scope_retainage_percent')['earlier'])->toBe([
            ['document' => 1, 'text' => 'five percent (5%)'], ['document' => 0, 'text' => 'ten percent (10%)'], ['document' => 2, 'text' => 'ten percent (10%)'],
        ])
        ->and(collect($form['groups'])->pluck('fields')->flatten(1)->firstWhere('code', 'selling_company_name')['earlier'])->toBe([]);
});

it('reads the notes, keeps only what the notes say, and marks the made-up title as a suggestion', function () {
    $id = $this->id;
    readNotes($this->template, [
        ['field' => $id('selling_company_name'), 'value' => 'Bayside Concrete Co.', 'quote' => 'Bayside Concrete Co.'],
        ['field' => $id('project_name'), 'value' => 'Lakewood Elementary School Addition', 'quote' => 'Lakewood Elementary School Addition project'],
        ['field' => $id('scope_name'), 'value' => 'Concrete Work', 'quote' => 'concrete foundations and slab on grade'],
        ['field' => $id('scope_amount'), 'value' => '$638,000', 'quote' => 'Contract sum: $638,000'],
        ['field' => $id('project_estimated_start_date'), 'value' => 'July 13, 2026', 'quote' => 'Start: July 13, 2026'],
        ['field' => $id('selling_company_default_signer_name'), 'value' => 'Luis Ferreira', 'quote' => 'Luis Ferreira, Owner'],
        ['field' => $id('selling_company_license_number'), 'value' => 'CGC0000000', 'quote' => 'License'],
        ['field' => $id('project_estimated_end_date'), 'value' => 'late November', 'quote' => 'Completion'],
        ['field' => $id('scope_retainage_percent'), 'value' => null, 'quote' => null],
    ]);

    $values = $this->postJson("/templates/{$this->template->id}/extract", ['notes' => BAYSIDE_NOTES])->assertOk()->json('values');

    expect($values[$id('selling_company_name')])->toBe(['text' => 'Bayside Concrete Co.', 'source' => 'notes', 'quote' => 'Bayside Concrete Co.'])
        ->and($values[$id('scope_name')])->toBe(['text' => 'Concrete Work', 'source' => 'suggested', 'quote' => 'concrete foundations and slab on grade'])
        ->and($values[$id('scope_amount')]['text'])->toBe('$638,000')
        ->and($values)->not->toHaveKey($id('selling_company_license_number'))
        ->and($values)->not->toHaveKey($id('project_estimated_end_date'))
        ->and($values)->not->toHaveKey($id('scope_retainage_percent'));

    Http::assertSent(fn ($request) => str_contains($request['messages'][1]['content'], 'Contract sum: $638,000')
        && ! str_contains($request['messages'][1]['content'], 'Palmetto'));
});

it('keeps a date the AI rewrote only when the quoted words of the notes say the same, in the notes’ words', function () {
    $id = $this->id;
    readNotes($this->template, [
        ['field' => $id('project_estimated_start_date'), 'value' => '2026-07-13', 'quote' => 'Start: July 13, 2026.'],
        ['field' => $id('project_estimated_end_date'), 'value' => '2026-11-21', 'quote' => 'Completion: November 20, 2026.'],
        ['field' => $id('scope_amount'), 'value' => '638000', 'quote' => 'Contract sum: $638,000.'],
    ]);

    $values = $this->postJson("/templates/{$this->template->id}/extract", ['notes' => BAYSIDE_NOTES])->json('values');

    expect($values[$id('project_estimated_start_date')])->toBe(['text' => 'July 13, 2026', 'source' => 'notes', 'quote' => 'Start: July 13, 2026.'])
        ->and($values[$id('scope_amount')]['text'])->toBe('$638,000')
        ->and($values)->not->toHaveKey($id('project_estimated_end_date'));
});

it('takes the project details from the most recent contract for the same project, never the rest', function () {
    $id = $this->id;
    readNotes($this->template, [
        ['field' => $id('project_name'), 'value' => 'Lakewood Elementary School Addition', 'quote' => 'Lakewood Elementary School Addition'],
    ]);

    $values = $this->postJson("/templates/{$this->template->id}/extract", ['notes' => BAYSIDE_NOTES])->json('values');

    expect($values[$id('project_number')])->toBe(['text' => 'NB-2026-047', 'source' => 'earlier_contract', 'document' => 1])
        ->and($values[$id('project_location_address')]['text'])->toBe('8800 Lakewood Ranch Road, Sarasota, FL 34240')
        ->and($values[$id('project_owner_name')]['text'])->toBe('Coastal County School Board')
        ->and($values[$id('project_name')]['source'])->toBe('notes')
        ->and($values)->not->toHaveKey($id('scope_retainage_percent'))
        ->and($values)->not->toHaveKey($id('selling_company_name'));
});

it('suggests the next subcontract number of the project, and refuses a number already used', function () {
    $id = $this->id;
    readNotes($this->template, [
        ['field' => $id('project_name'), 'value' => 'Lakewood Elementary School Addition', 'quote' => 'Lakewood Elementary School Addition'],
    ]);

    $values = $this->postJson("/templates/{$this->template->id}/extract", ['notes' => BAYSIDE_NOTES])->json('values');
    $fields = $this->postJson("/templates/{$this->template->id}/check", ['values' => [
        $id('scope_contract_number') => 'nb-2026-047-sc-005',
    ]])->json('fields');

    expect($values[$id('scope_contract_number')])->toBe(['text' => 'NB-2026-047-SC-006', 'source' => 'next_number', 'quote' => 'NB-2026-047-SC-005', 'document' => 1])
        ->and($fields[$id('scope_contract_number')])->toBe(['ok' => false, 'problem' => 'Already used in subcontract-palmetto-drywall.docx: each subcontract needs its own number.']);
});

it('suggests no number for a project none of the contracts was for', function () {
    $id = $this->id;
    readNotes($this->template, [['field' => $id('project_name'), 'value' => 'Harbor View Clinic', 'quote' => 'Harbor View Clinic']]);

    $values = $this->postJson("/templates/{$this->template->id}/extract", ['notes' => 'Harbor View Clinic, new project.'])->json('values');

    expect($values)->not->toHaveKey($id('scope_contract_number'))
        ->and($values)->not->toHaveKey($id('project_number'));
});

it('lets Renee type the values when the notes cannot be read', function () {
    $this->postJson("/templates/{$this->template->id}/extract", ['notes' => BAYSIDE_NOTES])
        ->assertOk()
        ->assertJsonPath('values', [])
        ->assertJsonPath('message', 'The notes could not be read automatically right now. Type the values in the form below.');
    $this->postJson("/templates/{$this->template->id}/extract", ['notes' => ''])->assertUnprocessable();
});

it('shows how each value will be written, and why a value cannot be read', function () {
    $id = $this->id;

    $fields = $this->postJson("/templates/{$this->template->id}/check", ['values' => [
        $id('scope_amount') => '$638,000',
        $id('contract_effective_date') => '7/1/2026',
        $id('project_estimated_end_date') => 'late November',
        $id('scope_retainage_percent') => '10',
        $id('selling_company_name') => '',
    ]])->assertOk()->json('fields');

    expect($fields[$id('scope_amount')])->toBe(['ok' => true, 'value' => ['kind' => 'money', 'value' => '63800000'], 'written' => ['$638,000.00', 'Six Hundred Thirty-Eight Thousand and 00/100 Dollars']])
        ->and($fields[$id('contract_effective_date')]['written'])->toBe(['July 1, 2026', '07/01/2026'])
        ->and($fields[$id('scope_retainage_percent')]['written'])->toBe(['ten percent (10%)'])
        ->and($fields[$id('project_estimated_end_date')])->toBe(['ok' => false, 'problem' => 'Write a date, for example July 13, 2026 or 7/13/2026.'])
        ->and($fields[$id('selling_company_name')])->toBe(['ok' => false, 'problem' => 'Missing.']);
});

it('returns 404 for an unknown template', function () {
    $this->getJson('/templates/01jzzzzzzzzzzzzzzzzzzzzzzz/form')->assertNotFound();
    $this->postJson('/templates/01jzzzzzzzzzzzzzzzzzzzzzzz/check', ['values' => []])->assertNotFound();
});
