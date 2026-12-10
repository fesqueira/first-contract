<?php

/*
 * T13 against the real OpenAI API, with the key from .env (the test configuration forces it empty
 * everywhere else). Not part of the normal run: `php artisan test --group=live`. Each run costs a
 * fraction of a cent and takes about 15 seconds. Skipped when .env has no key.
 *
 * The AI answer can vary between runs; what must not vary is the verified result below.
 */

use App\Services\Contracts\SampleContracts;
use App\Services\Docx\Alignment\ParagraphAligner;
use App\Services\Docx\DocxReader;
use App\Services\Docx\Fields\FieldDetector;
use App\Services\Mapping\FieldKind;
use App\Services\Mapping\FieldMapper;
use App\Services\Mapping\MappingSource;
use App\Services\Mapping\OpenAiClient;
use Dotenv\Dotenv;
use Illuminate\Http\Client\Factory as HttpFactory;

beforeEach(function () {
    $env = is_file(base_path('.env')) ? Dotenv::parse(file_get_contents(base_path('.env'))) : [];
    $key = $env['OPENAI_API_KEY'] ?? '';
    if (trim($key) === '') {
        $this->markTestSkipped('No OPENAI_API_KEY in .env.');
    }
    app()->bind(OpenAiClient::class, fn () => new OpenAiClient(
        app(HttpFactory::class), $key, $env['OPENAI_MODEL'] ?? 'gpt-4o-mini', timeout: 60,
    ));
});

it('maps the samples with the real AI', function () {
    $samples = app(SampleContracts::class);
    $documents = array_map(fn (string $name) => app(DocxReader::class)->read($samples->path($name)), $samples->names());
    $alignment = (new ParagraphAligner)->align($documents);
    $mapping = app(FieldMapper::class)->map($alignment, (new FieldDetector)->detect($alignment, $documents), $documents);

    $codes = fn (FieldKind $kind) => array_values(array_map(fn ($f) => $f->code, array_filter($mapping->fields, fn ($f) => $f->kind === $kind)));

    expect($mapping->source)->toBe(MappingSource::Ai)
        ->and($codes(FieldKind::Varies))->toBe([
            'scope_contract_number', 'project_name', 'scope_name', 'contract_effective_date', 'selling_company_name',
            'selling_company_issuing_office_address', 'project_number', 'project_location_address', 'project_owner_name',
            'selling_company_license_number', 'scope_amount_in_words', 'scope_amount', 'project_estimated_start_date',
            'project_estimated_end_date', 'scope_retainage_percent', 'selling_company_default_signer_name', null,
            'selling_company_default_signer_title',
        ])
        ->and($codes(FieldKind::Constant))->toEqualCanonicalizing([
            'buying_company_name', 'buying_company_issuing_office_address',
            'buying_company_default_signer_name', 'buying_company_default_signer_title',
        ])
        ->and($codes(FieldKind::Prose))->toBe(['scope_description'])
        ->and($mapping->forCode('buying_company_name')->field->values[0])->toBe('Northgate Builders, Inc.');
})->group('live');
