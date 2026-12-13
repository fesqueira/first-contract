<?php

/*
 * T26 specification: screen 6 downloads the checked contract (only once all seven checks passed and Renee confirmed it), keeps
 * Renee's choices as the template's standard, and sends the contract for revision to the reviewers she
 * selects from a list registered once in storage/app/private/reviewers.txt.
 */

use App\Mail\ContractForRevision;
use App\Services\Contracts\SampleContracts;
use App\Services\Templates\StoredTemplate;
use App\Services\Templates\TemplateCreator;
use App\Services\Templates\TemplateRepository;
use Illuminate\Http\UploadedFile;
use Illuminate\Mail\Attachment;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BaysideJob;
use Tests\Support\VariantContract;

beforeEach(function () {
    Storage::fake('local');
    $samples = app(SampleContracts::class);
    $this->files = array_map(fn (string $n) => ['path' => $samples->path($n), 'name' => $n], $samples->names());
});

/** Checks the Bayside contract of a template and returns the token of the checked file. */
function preparedBayside($test, StoredTemplate $template, bool $confirm = true, array $wording = [], bool $approve = true): string
{
    $inputs = BaysideJob::inputs($template);
    $retainage = $template->fields->forCode('scope_retainage_percent')->id();

    $token = $test->post("/templates/{$template->id}/ready", [
        'file' => new UploadedFile(BaysideJob::file($template, $inputs, $wording), 'contract.docx', null, null, true),
        'job' => json_encode(['values' => $inputs, 'wording' => $wording, 'confirmations' => $confirm ? [$retainage => '10'] : []]),
    ], ['Accept' => 'application/json'])->assertOk()->json('token');
    if ($confirm && $approve) {
        $test->postJson("/ready/{$token}/confirm")->assertOk();
    }

    return $token;
}

it('opens the download and the sending only after Renee confirms the compared contract', function () {
    $template = app(TemplateCreator::class)->create('Subcontracts', $this->files, useAi: false);
    $this->postJson('/reviewers', ['email' => 'legal@northgate.com']);
    $token = preparedBayside($this, $template, approve: false);
    $blocked = preparedBayside($this, $template, confirm: false);

    $this->getJson("/ready/{$token}/download")->assertStatus(409)->assertJsonPath('message', 'Confirm the contract before downloading it.');
    $this->postJson("/ready/{$token}/send", ['emails' => ['legal@northgate.com']])->assertStatus(409)->assertJsonPath('message', 'Confirm the contract before sending it.');
    $this->postJson("/ready/{$blocked}/confirm")->assertStatus(409);
    $this->postJson('/ready/'.str_repeat('a', 26).'/confirm')->assertNotFound();

    $first = $this->postJson("/ready/{$token}/confirm")->assertOk()->json('confirmed_at');
    $this->travel(5)->minutes();

    expect($first)->not->toBeNull()
        ->and($this->postJson("/ready/{$token}/confirm")->json('confirmed_at'))->toBe($first);
    $this->get("/ready/{$token}/download")->assertOk();
});

it('downloads the checked contract under this job’s name, and only once every check passed', function () {
    $template = app(TemplateCreator::class)->create('Subcontracts', $this->files, useAi: false);
    $ready = preparedBayside($this, $template);
    $blocked = preparedBayside($this, $template, confirm: false);

    $response = $this->get("/ready/{$ready}/download")->assertOk();

    expect($response->headers->get('content-disposition'))->toContain('Subcontract NB-2026-047-SC-006 - Bayside Concrete Co.docx')
        ->and(file_get_contents($response->getFile()->getPathname()))->toBe(Storage::disk('local')->get("prepared/{$ready}.docx"));
    $this->getJson("/ready/{$blocked}/download")->assertStatus(409)->assertJsonPath('message', 'This contract has not passed every check: it cannot be downloaded.');
    $this->get('/ready/'.str_repeat('a', 26).'/download')->assertNotFound();
});

it('registers reviewers once, one email per line in a text file, and lists them for the next contracts', function () {
    $this->getJson('/reviewers')->assertOk()->assertExactJson(['emails' => []]);

    $this->postJson('/reviewers', ['email' => 'legal@northgate.com'])->assertOk();
    $this->postJson('/reviewers', ['email' => 'priya@counsel.example'])->assertOk();
    $this->postJson('/reviewers', ['email' => 'LEGAL@northgate.com'])->assertOk()->assertExactJson(['emails' => ['legal@northgate.com', 'priya@counsel.example']]);
    $this->postJson('/reviewers', ['email' => 'not an email'])->assertUnprocessable()->assertJsonPath('errors.email.0', 'Write an email address, for example legal@northgate.com.');

    expect(Storage::disk('local')->get('reviewers.txt'))->toBe("legal@northgate.com\npriya@counsel.example\n");
    $this->getJson('/reviewers')->assertExactJson(['emails' => ['legal@northgate.com', 'priya@counsel.example']]);
    $this->deleteJson('/reviewers', ['email' => 'legal@northgate.com'])->assertExactJson(['emails' => ['priya@counsel.example']]);
});

it('sends the checked contract for revision to every selected reviewer at once, with the file attached', function () {
    Mail::fake();
    $template = app(TemplateCreator::class)->create('Northgate & partners', $this->files, useAi: false);
    $token = preparedBayside($this, $template);
    $this->postJson('/reviewers', ['email' => 'legal@northgate.com']);
    $this->postJson('/reviewers', ['email' => 'priya@counsel.example']);

    $answer = $this->postJson("/ready/{$token}/send", ['emails' => ['legal@northgate.com', 'priya@counsel.example']])->assertOk()->json();

    expect($answer['sent_to'])->toBe(['legal@northgate.com', 'priya@counsel.example'])->and($answer['clauses'])->toBe([]);
    $checked = Attachment::fromPath(Storage::disk('local')->path("prepared/{$token}.docx"))->as('Subcontract NB-2026-047-SC-006 - Bayside Concrete Co.docx')
        ->withMime('application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    Mail::assertSent(ContractForRevision::class, function (ContractForRevision $mail) use ($checked) {
        return $mail->hasTo('legal@northgate.com') && $mail->hasTo('priya@counsel.example')
            && $mail->hasAttachment($checked)
            && $mail->envelope()->subject === 'For revision: Subcontract NB-2026-047-SC-006 – Bayside Concrete Co.'
            && count($mail->attachments()) === 1
            && str_contains($mail->render(), 'No clause was flagged: please review the contract as a whole.')
            && str_contains($mail->render(), 'made from the template "Northgate & partners".')
            && str_contains($mail->render(), 'before it is signed: Subcontract NB-2026-047-SC-006 – Bayside Concrete Co.'."\n");
    });
});

it('names every flagged clause in the email, with the wording used and the other versions', function () {
    Mail::fake();
    $template = app(TemplateCreator::class)->create('Subcontracts', [...$this->files, ['path' => VariantContract::make(), 'name' => VariantContract::NAME]], useAi: false);
    $row = $template->wording[0]->row;
    $chosen = collect($template->wording[0]->variants)->search(fn ($v) => $v->text === VariantContract::ARBITRATION);
    $token = preparedBayside($this, $template, wording: [$row => $chosen]);
    $this->postJson('/reviewers', ['email' => 'legal@northgate.com']);

    $answer = $this->postJson("/ready/{$token}/send", ['emails' => ['legal@northgate.com'], 'flags' => [$row], 'wording' => [$row => $chosen]])->assertOk()->json();

    expect($answer['clauses'])->toBe(['Governing law · 8.1']);
    Mail::assertSent(ContractForRevision::class, function (ContractForRevision $mail) {
        $text = $mail->render();

        return str_contains($text, 'One clause was flagged for your attention.')
            && str_contains($text, "1. Governing law · 8.1\n   Used in this contract:\n   \"".VariantContract::ARBITRATION.'"')
            && str_contains($text, VariantContract::VENUE)
            && str_contains($text, 'subcontract-palmetto-drywall.docx');
    });
});

it('refuses to send to an address that is not registered, to nobody, or a contract that did not pass', function () {
    Mail::fake();
    $template = app(TemplateCreator::class)->create('Subcontracts', $this->files, useAi: false);
    $ready = preparedBayside($this, $template);
    $blocked = preparedBayside($this, $template, confirm: false);
    $this->postJson('/reviewers', ['email' => 'legal@northgate.com']);

    $this->postJson("/ready/{$ready}/send", ['emails' => ['someone@else.com']])->assertUnprocessable()->assertJsonPath('message', 'someone@else.com is not registered.');
    $this->postJson("/ready/{$ready}/send", ['emails' => []])->assertUnprocessable()->assertJsonPath('errors.emails.0', 'Select at least one email.');
    $this->postJson("/ready/{$blocked}/send", ['emails' => ['legal@northgate.com']])->assertStatus(409);
    Mail::assertNothingSent();
});

it('keeps the wording chosen, the flags and the decision as the template’s standard, and clears flags once reviewed', function () {
    $template = app(TemplateCreator::class)->create('Subcontracts', [...$this->files, ['path' => VariantContract::make(), 'name' => VariantContract::NAME]], useAi: false);
    $row = $template->wording[0]->row;
    $retainage = $template->fields->forCode('scope_retainage_percent')->id();

    $saved = $this->postJson("/templates/{$template->id}/standard", ['wording' => [$row => 1, 99 => 0], 'flags' => [$row, 99], 'decisions' => [$retainage => '10']])->assertOk()->json();
    $reviewed = $this->postJson("/templates/{$template->id}/standard", ['flags' => []])->assertOk()->json();

    expect($saved['wording_choices'])->toBe([(string) $row => 1])
        ->and($saved['counsel_flags'])->toBe([$row])
        ->and($saved['decisions'][$retainage])->toBe(['kind' => 'percent', 'value' => '10'])
        ->and($reviewed['counsel_flags'])->toBe([])
        ->and($reviewed['wording_choices'])->toBe([(string) $row => 1])
        ->and(app(TemplateRepository::class)->find($template->id)->wordingChoices)->toBe([$row => 1]);
    $this->postJson('/templates/'.str_repeat('a', 26).'/standard', ['flags' => []])->assertNotFound();
});
