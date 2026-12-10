<?php

/*
 * T13 specification on the three sample contracts.
 *
 * API under test
 *   app(FieldMapper::class)->map(Alignment, FieldSet, list<DocxDocument>, useAi = true): FieldMapping
 *   FieldMapping->source        MappingSource      ai | rules
 *   FieldMapping->fields        list<MappedField>  values that change (F…), then constants (C…), then prose (P…)
 *   FieldMapping->notes         list<string>       how it was mapped, and suggestions that were dropped
 *   MappedField->field          Field              with every occurrence located down to the runs
 *   MappedField->kind           FieldKind          varies | constant | prose
 *   MappedField->code / label / type               the catalog field, or null when no code fits
 *   MappedField->source / reason / issues
 *
 * Rules
 *   1. With an AI key the AI suggests (retrieval-augmented: conditions from resources/analysis/conditions.md);
 *      without one, or when the AI fails, the cues of the same conditions are matched literally.
 *   2. Every suggestion is verified by code: catalog code exists, values fit its type, values that change never
 *      take a buying company code, a constant is written in every file, prose is a wording_differs row.
 *   3. The catalog is extended with contract_effective_date and scope_retainage_percent (T14). The signature
 *      dates (03/09/2026) are the effective date in another format: linking them is T15, so they stay unmapped.
 */

use App\Services\Contracts\SampleContracts;
use App\Services\Docx\Alignment\ParagraphAligner;
use App\Services\Docx\DocxReader;
use App\Services\Docx\Fields\FieldDetector;
use App\Services\Mapping\FieldKind;
use App\Services\Mapping\FieldMapper;
use App\Services\Mapping\FieldMapping;
use App\Services\Mapping\MappingSource;
use App\Services\Mapping\OpenAiClient;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

const SAMPLE_CODES = [
    'F1' => 'scope_contract_number', 'F2' => 'project_name', 'F3' => 'scope_name', 'F4' => 'contract_effective_date',
    'F5' => 'selling_company_name', 'F6' => 'selling_company_issuing_office_address', 'F7' => 'project_number',
    'F8' => 'project_location_address', 'F9' => 'project_owner_name', 'F10' => 'selling_company_license_number',
    'F11' => 'scope_amount_in_words', 'F12' => 'scope_amount', 'F13' => 'project_estimated_start_date',
    'F14' => 'project_estimated_end_date', 'F15' => 'scope_retainage_percent', 'F16' => 'selling_company_default_signer_name',
    'F17' => null, 'F18' => 'selling_company_default_signer_title',
];

beforeEach(function () {
    $samples = app(SampleContracts::class);
    $this->documents = array_map(fn (string $name) => app(DocxReader::class)->read($samples->path($name)), $samples->names());
    $this->alignment = (new ParagraphAligner)->align($this->documents);
    $this->fields = (new FieldDetector)->detect($this->alignment, $this->documents);
    $this->map = fn (bool $useAi = true): FieldMapping => app(FieldMapper::class)->map($this->alignment, $this->fields, $this->documents, $useAi);
});

/** Pretend an AI key is set and the API answers with $answer (or fails with $status). */
function fakeAi(array $answer = [], int $status = 200): void
{
    app()->bind(OpenAiClient::class, fn () => new OpenAiClient(app(HttpFactory::class), 'test-key'));
    Http::preventStrayRequests();
    Http::fake(['api.openai.com/*' => Http::response(
        $status === 200 ? ['choices' => [['message' => ['content' => json_encode($answer), 'refusal' => null]]]] : ['error' => ['message' => 'down']],
        $status,
    )]);
}

function aiAnswer(array $codes = SAMPLE_CODES, ?array $constants = null, ?array $prose = null): array
{
    return [
        'labels' => array_map(fn ($id, $code) => ['field_id' => $id, 'code' => $code, 'reason' => 'AI reason.'], array_keys($codes), $codes),
        'constants' => $constants ?? [
            ['code' => 'buying_company_name', 'value' => 'Northgate Builders, Inc.', 'row' => 4, 'reason' => 'Opening paragraph, before (“Contractor”).'],
            ['code' => 'buying_company_issuing_office_address', 'value' => '1450 Harbor Point Drive, Suite 300, Tampa, FL 33602', 'row' => 4, 'reason' => 'Contractor offices.'],
            ['code' => 'buying_company_default_signer_name', 'value' => 'Daniel R. Whitaker', 'row' => 44, 'reason' => 'Name under CONTRACTOR.'],
            ['code' => 'buying_company_default_signer_title', 'value' => 'Vice President of Operations', 'row' => 46, 'reason' => 'Title under CONTRACTOR.'],
        ],
        'prose' => $prose ?? [['row' => 19, 'code' => 'scope_description', 'reason' => 'Describes the work.']],
    ];
}

function codesOf(FieldMapping $mapping, FieldKind $kind): array
{
    $fields = array_filter($mapping->fields, fn ($f) => $f->kind === $kind);

    return array_combine(array_map(fn ($f) => $f->field->id, $fields), array_map(fn ($f) => $f->code, $fields));
}

it('maps the samples by the rules when no AI key is set', function () {
    $mapping = ($this->map)();

    expect($mapping->source)->toBe(MappingSource::Rules)
        ->and($mapping->notes[0])->toContain('No AI key is set')
        ->and(codesOf($mapping, FieldKind::Varies))->toBe(SAMPLE_CODES)
        ->and(codesOf($mapping, FieldKind::Constant))->toBe(['C1' => 'buying_company_name', 'C2' => 'buying_company_default_signer_name', 'C3' => 'buying_company_default_signer_title'])
        ->and(codesOf($mapping, FieldKind::Prose))->toBe(['P1' => 'scope_description']);
});

it('finds every place a constant is written, capitals included', function () {
    $northgate = ($this->map)()->forCode('buying_company_name');

    expect($northgate->field->values)->toBe(['Northgate Builders, Inc.', 'Northgate Builders, Inc.', 'Northgate Builders, Inc.'])
        ->and(array_map(fn ($o) => [$o->story->value, $o->heading, $o->uppercase], $northgate->field->occurrences))->toBe([
            ['header', null, true], ['body', null, false], ['body', 'NOTICES', false], ['body', 'SIGNATURES', true],
        ]);
});

it('takes the scope description as one value per contract', function () {
    $scope = ($this->map)()->forCode('scope_description');
    $location = $scope->field->occurrences[0]->locations[1];

    expect($scope->field->values[1])->toStartWith('Cold-formed metal stud framing')
        ->and($location->start)->toBe(0)
        ->and($location->wholeRuns)->toBeTrue();
});

it('uses the AI answer when a key is set, with retrieved conditions and a strict schema', function () {
    fakeAi(aiAnswer());

    $mapping = ($this->map)();

    expect($mapping->source)->toBe(MappingSource::Ai)
        ->and($mapping->notes)->toBe([])
        ->and(codesOf($mapping, FieldKind::Varies))->toBe(SAMPLE_CODES)
        ->and($mapping->forCode('buying_company_issuing_office_address')->field->occurrences)->toHaveCount(2)
        ->and($mapping->forField('F2')->reason)->toBe('AI reason.');

    Http::assertSent(function (Request $request) {
        $payload = json_decode($request['messages'][1]['content'], true);
        $conditions = implode("\n", $payload['conditions']);

        return $request->url() === 'https://api.openai.com/v1/chat/completions'
            && $request->hasHeader('Authorization', 'Bearer test-key')
            && $request['model'] === 'gpt-4o-mini'
            && $request['response_format']['json_schema']['strict'] === true
            && str_contains($conditions, 'Who the values describe')
            && str_contains($conditions, 'Code: project_estimated_start_date')
            && count($payload['fields']) === 18
            && str_contains($payload['fields'][12]['contexts'][0], 'commence the Work on ⟦April 20, 2026⟧')
            && $payload['prose'][0]['row'] === 19;
    });
});

it('falls back to the rules when the AI fails', function () {
    fakeAi(status: 500);

    $mapping = ($this->map)();

    expect($mapping->source)->toBe(MappingSource::Rules)
        ->and($mapping->notes[0])->toBe('The AI answered with an error (HTTP 500). Matched by the rules of the analysis conditions instead.')
        ->and(codesOf($mapping, FieldKind::Varies))->toBe(SAMPLE_CODES);
});

it('does not call the AI when asked to use the rules', function () {
    fakeAi(aiAnswer());

    expect(($this->map)(false)->source)->toBe(MappingSource::Rules);
    Http::assertNothingSent();
});

it('drops AI labels that fail the checks and says why', function () {
    fakeAi(aiAnswer([
        ...SAMPLE_CODES,
        'F2' => 'made_up_code',
        'F5' => 'buying_company_name',
        'F12' => 'project_estimated_start_date',
        'F4' => 'project_estimated_start_date',
    ]));

    $mapping = ($this->map)();

    expect($mapping->forField('F2')->code)->toBeNull()
        ->and($mapping->forField('F2')->issues[0])->toContain('“made_up_code” is not in the catalog')
        ->and($mapping->forField('F5')->code)->toBeNull()
        ->and($mapping->forField('F5')->issues[0])->toContain('the same in every file, but this value changes')
        ->and($mapping->forField('F12')->code)->toBeNull()
        ->and($mapping->forField('F12')->issues[0])->toContain('do not fit the date type of Start Date')
        ->and($mapping->forField('F13')->issues[0])->toBe('Start Date is also suggested for F4: check which one it is.');
});

it('drops constants that are not written in every file or clash with a changing value', function () {
    fakeAi(aiAnswer(constants: [
        ['code' => 'buying_company_license', 'value' => 'CGC1500000', 'row' => 4, 'reason' => 'Invented.'],
        ['code' => 'project_name', 'value' => 'Northgate Builders, Inc.', 'row' => 4, 'reason' => 'Wrong.'],
        ['code' => 'buying_company_issuing_office_address', 'value' => 'Northgate Builders, Inc.', 'row' => 4, 'reason' => 'Wrong type.'],
        ['code' => 'buying_company_default_signer_name', 'value' => 'Daniel R. Whitaker', 'row' => 44, 'reason' => 'Right.'],
    ]));

    $mapping = ($this->map)();

    expect(codesOf($mapping, FieldKind::Constant))->toBe(['C1' => 'buying_company_default_signer_name'])
        ->and($mapping->notes)->toBe([
            'Constant “CGC1500000” for buying_company_license not used: it is not written in every file.',
            'Constant “Northgate Builders, Inc.” for project_name not used: Project Name is already a value that changes (F2).',
            'Constant “Northgate Builders, Inc.” for buying_company_issuing_office_address not used: it does not fit the address type of General Contractor Office Address.',
        ]);
});

it('only takes prose from rows whose wording differs', function () {
    fakeAi(aiAnswer(prose: [
        ['row' => 36, 'code' => 'scope_description', 'reason' => 'Governing law, wrong.'],
        ['row' => 19, 'code' => null, 'reason' => 'Unsure.'],
    ]));

    $mapping = ($this->map)();

    expect(codesOf($mapping, FieldKind::Prose))->toBe([])
        ->and($mapping->notes)->toBe(['Row 36 as scope_description not used: the row is not one whose wording differs.']);
});

it('serialises to JSON for the client', function () {
    $json = json_decode(json_encode(($this->map)()), true);

    expect(array_keys($json))->toBe(['documents', 'source', 'fields', 'notes'])
        ->and(array_keys($json['fields'][0]))->toBe(['field', 'kind', 'code', 'label', 'type', 'source', 'reason', 'issues'])
        ->and($json['fields'][0]['field']['id'])->toBe('F1')
        ->and($json['fields'][0]['label'])->toBe('Subcontract Number');
});
