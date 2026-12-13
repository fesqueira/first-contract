<?php

/*
 * T25 specification, with T31, T32, T33 and T35: POST /templates/{id}/ready runs the seven conditions of
 * "ready to send" (section 2) on the contract file the browser produced, after cleaning its file details.
 * The contract is ready only when all seven pass.
 */

use App\Services\Contracts\SampleContracts;
use App\Services\Templates\StoredTemplate;
use App\Services\Templates\TemplateCreator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BaysideJob;
use Tests\Support\VariantContract;

beforeEach(function () {
    Storage::fake('local');
    $samples = app(SampleContracts::class);
    $files = array_map(fn (string $n) => ['path' => $samples->path($n), 'name' => $n], $samples->names());
    $this->template = app(TemplateCreator::class)->create('Subcontracts', $files, useAi: false);
    $this->inputs = BaysideJob::inputs($this->template);
    $this->retainage = $this->template->fields->forCode('scope_retainage_percent')->id();
});

/** Sends a contract file to be checked and returns the answer, with the checks by id. */
function checkReady($test, StoredTemplate $template, string $path, array $inputs, array $extra = []): array
{
    $answer = $test->post("/templates/{$template->id}/ready", [
        'file' => new UploadedFile($path, 'contract.docx', null, null, true),
        'job' => json_encode(['values' => $inputs, ...$extra]),
    ], ['Accept' => 'application/json'])->assertOk()->json();
    $answer['by_id'] = collect($answer['checks'])->keyBy('id')->all();

    return $answer;
}

it('passes all seven checks for the Bayside contract once Renee confirms the retainage', function () {
    $file = BaysideJob::file($this->template, $this->inputs);

    $answer = checkReady($this, $this->template, $file, $this->inputs, ['confirmations' => [$this->retainage => '10']]);

    expect($answer['ready'])->toBeTrue()
        ->and(collect($answer['checks'])->pluck('id')->all())->toBe(['fields', 'amount', 'dates', 'integrity', 'deviations', 'header_footer', 'opens'])
        ->and(collect($answer['checks'])->every(fn ($c) => $c['ok'] && $c['problems'] === []))->toBeTrue()
        ->and($answer['by_id']['amount']['passed'])->toBe(['“Six Hundred Thirty-Eight Thousand and 00/100 Dollars” = $638,000.00'])
        ->and($answer['by_id']['deviations']['passed'])->toBe(['Retainage: ten percent (10%) confirmed for this contract.'])
        ->and($answer['by_id']['header_footer']['passed'])->toContain(
            'Header: subcontract number NB-2026-047-SC-006, the same as in the body.',
            'Header: project name Lakewood Elementary School Addition, the same as in the body.',
            'Footer: subcontractor name Bayside Concrete Co., the same as in the body.',
            'Footer: the page number is still filled in by Word.',
            'Footer: the page count is still filled in by Word.',
            'File details: the title is “Subcontract NB-2026-047-SC-006”.',
        );
});

it('compares the contract with the earlier ones: retainage first, the same or different from the most recent contract', function () {
    $compare = function (string $retainage) {
        $inputs = BaysideJob::inputs($this->template, ['scope_retainage_percent' => $retainage]);

        return checkReady($this, $this->template, BaysideJob::file($this->template, $inputs), $inputs)['comparison'];
    };

    $five = $compare('5');
    $ten = $compare('10');
    $values = collect($five['values'])->keyBy('label');

    expect($five['terms'])->toHaveCount(1)
        ->and($five['terms'][0])->toMatchArray(['field' => $this->retainage, 'value' => 'five percent (5%)', 'status' => 'same'])
        ->and(array_column($five['terms'][0]['previous'], 'value'))->toBe(['five percent (5%)', 'ten percent (10%)', 'ten percent (10%)'])
        ->and($five['terms'][0]['previous'][0])->toMatchArray(['name' => 'subcontract-palmetto-drywall.docx', 'same' => true, 'latest' => true])
        // Two of the three contracts say 10%: still different, because the most recent one is the reference.
        ->and($ten['terms'][0]['status'])->toBe('different')
        ->and($values->firstWhere('value', '$638,000.00')['status'])->toBe('different')
        ->and($values->firstWhere('value', 'Lakewood Elementary School Addition')['status'])->toBe('same');
});

it('cleans the file details of the checked file: this job’s number in the title, today’s dates, no preview of the old contract', function () {
    $answer = checkReady($this, $this->template, BaysideJob::file($this->template, $this->inputs), $this->inputs);
    $path = Storage::disk('local')->path("prepared/{$answer['token']}.docx");
    $zip = new ZipArchive;
    $zip->open($path);
    $core = $zip->getFromName('docProps/core.xml');

    expect($core)->toContain('<dc:title>Subcontract NB-2026-047-SC-006</dc:title>')
        ->not->toContain('SC-005', '2013-12-23')
        ->and($core)->toContain(now()->utc()->format('Y-m-d'))
        ->and($zip->locateName('docProps/thumbnail.jpeg'))->toBeFalse()
        ->and($zip->getFromName('_rels/.rels'))->not->toContain('thumbnail');
});

it('blocks the contract until every deviation is confirmed, and again when the value changes after confirming', function () {
    $file = BaysideJob::file($this->template, $this->inputs);

    $unconfirmed = checkReady($this, $this->template, $file, $this->inputs);
    $stale = checkReady($this, $this->template, $file, $this->inputs, ['confirmations' => [$this->retainage => '5']]);

    expect($unconfirmed['ready'])->toBeFalse()
        ->and($unconfirmed['by_id']['deviations']['problems'])->toBe(['Retainage needs a decision.'])
        ->and(collect($unconfirmed['checks'])->where('ok', false)->pluck('id')->all())->toBe(['deviations'])
        ->and($stale['by_id']['deviations']['problems'])->toBe(['Retainage changed after it was confirmed: confirm it again.']);
});

it('catches a contract that still carries an earlier contract’s values: body, header, footer', function () {
    $palmetto = app(SampleContracts::class)->path('subcontract-palmetto-drywall.docx');

    $answer = checkReady($this, $this->template, $palmetto, $this->inputs, ['confirmations' => [$this->retainage => '10']]);

    expect($answer['ready'])->toBeFalse()
        ->and($answer['by_id']['fields']['problems'])->toContain(
            '“Palmetto Drywall & Framing Co.” from subcontract-palmetto-drywall.docx is still in the contract.',
            '“$412,750.00” from subcontract-palmetto-drywall.docx is still in the contract.',
        )
        ->and($answer['by_id']['amount']['problems'])->toBe(['$412,750.00 is not the amount entered for this job.'])
        ->and($answer['by_id']['integrity']['ok'])->toBeFalse()
        ->and($answer['by_id']['header_footer']['problems'])->toContain(
            'The header does not show this contract\'s subcontract number (NB-2026-047-SC-006).',
            '“NB-2026-047-SC-005” from subcontract-palmetto-drywall.docx is still in the header.',
            '“Palmetto Drywall & Framing Co.” from subcontract-palmetto-drywall.docx is still in the footer.',
        )
        ->and($answer['by_id']['opens']['ok'])->toBeTrue();
});

it('fails the integrity check when one word of the legal text changed, and says where', function () {
    $file = BaysideJob::tamper(BaysideJob::file($this->template, $this->inputs), 'word/document.xml',
        fn (string $xml) => preg_replace('/shall indemnify/', 'may indemnify', $xml, 1));

    $answer = checkReady($this, $this->template, $file, $this->inputs, ['confirmations' => [$this->retainage => '10']]);

    expect($answer['ready'])->toBeFalse()
        ->and(collect($answer['checks'])->where('ok', false)->pluck('id')->all())->toBe(['integrity'])
        ->and($answer['by_id']['integrity']['problems'])->toHaveCount(1)
        ->and($answer['by_id']['integrity']['problems'][0])->toStartWith('A paragraph of the body differs from the approved text:')
        ->toContain('may indemnify')->toContain('shall indemnify');
});

it('notices when the page numbers are gone from the footer', function () {
    $file = BaysideJob::tamper(BaysideJob::file($this->template, $this->inputs), 'word/footer1.xml',
        fn (string $xml) => str_replace(' NUMPAGES ', ' ', $xml));

    $answer = checkReady($this, $this->template, $file, $this->inputs, ['confirmations' => [$this->retainage => '10']]);

    expect($answer['by_id']['header_footer']['problems'])->toBe(['The page count is missing from the footer.']);
});

it('checks that the work starts before it is completed', function () {
    $inputs = BaysideJob::inputs($this->template, ['project_estimated_start_date' => 'December 1, 2026']);

    $answer = checkReady($this, $this->template, BaysideJob::file($this->template, $inputs), $inputs, ['confirmations' => [$this->retainage => '10']]);

    expect($answer['by_id']['dates']['problems'])->toBe(['The completion date (November 20, 2026) is not after the start date (December 1, 2026). Correct one of the two.'])
        ->and(collect($answer['checks'])->where('ok', false)->pluck('id')->all())->toBe(['dates']);
});

it('refuses a contract that takes effect after the work starts or after it is completed', function (string $effective, ?string $problem) {
    $inputs = BaysideJob::inputs($this->template, ['contract_effective_date' => $effective]);
    $id = $this->template->fields->forCode('contract_effective_date')->id();

    $answer = checkReady($this, $this->template, BaysideJob::file($this->template, $inputs), $inputs, ['confirmations' => [$this->retainage => '10']]);
    $form = $this->postJson("/templates/{$this->template->id}/check", ['values' => $inputs])->assertOk()->json("fields.{$id}");

    expect($answer['ready'])->toBe($problem === null)
        ->and($answer['by_id']['dates']['problems'])->toBe($problem === null ? [] : [$problem])
        ->and($form['ok'])->toBe($problem === null)
        ->and($form['problem'] ?? null)->toBe($problem);
})->with([
    'after completion' => ['December 10, 2026', 'The effective date (December 10, 2026) is after the completion date (November 20, 2026): the contract would begin when the work is already finished. Write July 13, 2026 or an earlier date.'],
    'after the start' => ['August 3, 2026', 'The effective date (August 3, 2026) is after the start date (July 13, 2026): the work would begin without a contract. Write July 13, 2026 or an earlier date.'],
    'the day the work starts' => ['July 13, 2026', null],
    'before the start' => ['June 22, 2026', null],
]);

it('does not count a suggestion Renee has not checked', function () {
    $number = $this->template->fields->forCode('scope_contract_number')->id();

    $answer = checkReady($this, $this->template, BaysideJob::file($this->template, $this->inputs), $this->inputs, [
        'sources' => [$number => 'next_number'], 'confirmations' => [$this->retainage => '10'],
    ]);

    expect($answer['by_id']['fields']['problems'])->toBe(['Subcontract Number: the suggested value has not been checked yet.']);
});

it('says plainly when the file is not a Word document, without pretending to check the rest', function () {
    $path = tempnam(sys_get_temp_dir(), 'notdocx');
    file_put_contents($path, 'not a contract');

    $answer = checkReady($this, $this->template, $path, $this->inputs, ['confirmations' => [$this->retainage => '10']]);

    expect($answer['ready'])->toBeFalse()
        ->and($answer['by_id']['opens']['problems'])->toBe(['The file is not a Word document: it cannot be opened.'])
        ->and($answer['by_id']['integrity']['problems'])->toBe(['Not checked: the contract file could not be read.']);
});

it('refuses a request without a file, and an unknown template', function () {
    $this->postJson("/templates/{$this->template->id}/ready", ['job' => json_encode(['values' => []])])->assertUnprocessable()->assertJsonValidationErrors('file');
    $this->postJson('/templates/'.str_repeat('a', 26).'/ready', [])->assertNotFound();
});

it('passes the integrity check with a clause added or removed by Renee’s choice, and fails it when the clause is not where it should be', function () {
    $samples = app(SampleContracts::class);
    $files = array_map(fn (string $n) => ['path' => $samples->path($n), 'name' => $n], $samples->names());
    $added = app(TemplateCreator::class)->create('Added', [...$files, ['path' => VariantContract::make(reworded: false, extraClause: true), 'name' => VariantContract::NAME]], useAi: false);
    $removed = app(TemplateCreator::class)->create('Removed', [...$files, ['path' => VariantContract::make('June 1, 2026', reworded: false, extraClause: true), 'name' => VariantContract::NAME]], useAi: false);
    $choice = function (StoredTemplate $template, bool $with) {
        $difference = collect($template->wording)->firstWhere('kind', 'added_or_removed');

        return [$difference->row => collect($difference->variants)->search(fn ($v) => ($v->text !== null) === $with)];
    };
    $run = function (StoredTemplate $template, array $wording, ?string $file = null) {
        $inputs = BaysideJob::inputs($template);
        $confirmations = [$template->fields->forCode('scope_retainage_percent')->id() => '10'];

        return checkReady($this, $template, $file ?? BaysideJob::file($template, $inputs, $wording), $inputs, ['wording' => $wording, 'confirmations' => $confirmations]);
    };

    $withClause = $run($added, $choice($added, true));
    $withoutClause = $run($removed, $choice($removed, false));
    $notAdded = $run($added, $choice($added, true), BaysideJob::file($added, BaysideJob::inputs($added)));

    expect($withClause['ready'])->toBeTrue()
        ->and($withClause['by_id']['integrity']['passed'][0])->toContain('All 52 paragraphs')
        ->and($withoutClause['ready'])->toBeTrue()
        ->and($notAdded['by_id']['integrity']['problems'])->toBe(['The body is missing a paragraph: “'.VariantContract::EXTRA_CLAUSE.'”.']);
});
