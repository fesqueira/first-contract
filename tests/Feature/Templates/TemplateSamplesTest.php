<?php

/*
 * A contract Renee confirmed can join the contracts its template is made from, so "most recent" keeps
 * meaning something without a new template, and can be taken out again. Field names, wording choices,
 * flags and decisions are kept; the AI is not called.
 */

use App\Services\Contracts\SampleContracts;
use App\Services\Job\FillPlanBuilder;
use App\Services\Templates\StoredTemplate;
use App\Services\Templates\TemplateCreator;
use App\Services\Templates\TemplateRepository;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BaysideJob;
use Tests\Support\VariantContract;

beforeEach(function () {
    Storage::fake('local');
    $samples = app(SampleContracts::class);
    $this->files = array_map(fn (string $n) => ['path' => $samples->path($n), 'name' => $n], $samples->names());
    $this->create = fn (array $extra = []) => app(TemplateCreator::class)->create('Subcontracts', [...$this->files, ...$extra], useAi: false);
    $this->reload = fn (StoredTemplate $t) => app(TemplateRepository::class)->find($t->id);
});

/** Makes the Bayside contract from a template, confirms it, and returns the token of its file. */
function confirmedBayside($test, StoredTemplate $template, array $changes = [], array $wording = []): string
{
    $inputs = BaysideJob::inputs($template, ['scope_retainage_percent' => '5', ...$changes]);
    $retainage = $template->fields->forCode('scope_retainage_percent')->id();
    $answer = $test->post("/templates/{$template->id}/ready", [
        'file' => new UploadedFile(BaysideJob::file($template, $inputs, $wording), 'contract.docx', null, null, true),
        'job' => json_encode(['values' => $inputs, 'wording' => $wording, 'confirmations' => [$retainage => $inputs[$retainage]]]),
    ], ['Accept' => 'application/json'])->assertOk()->json();
    expect(collect($answer['checks'])->flatMap(fn ($c) => $c['problems'])->all())->toBe([]);
    $test->postJson("/ready/{$answer['token']}/confirm")->assertOk();

    return $answer['token'];
}

it('adds the confirmed contract: it becomes the reference, its values the latest, with the fields named as before and no AI call', function () {
    $before = ($this->create)();
    config(['services.openai.key' => 'test-key']);
    Http::fake();
    $token = confirmedBayside($this, $before);

    $saved = $this->postJson("/ready/{$token}/add-to-template")->assertOk()->json();
    $after = ($this->reload)($before);
    $names = fn (StoredTemplate $t) => collect($t->fields->primaries())->mapWithKeys(fn ($f) => [$f->id() => $f->mapped->code])->all();

    Http::assertNothingSent();
    expect($saved['documents'])->toHaveCount(4)
        ->and($saved['documents'][3])->toMatchArray(['name' => 'Subcontract NB-2026-047-SC-006 - Bayside Concrete Co.docx', 'date' => '2026-07-01', 'token' => $token])
        ->and($after->base)->toBe(3)
        ->and($after->createdAt)->toBe($before->createdAt)
        ->and($names($after))->toBe($names($before))
        ->and($after->wording)->toBe([])
        ->and($after->fields->forCode('scope_amount')->mapped->field->values[3])->toBe('$638,000.00')
        ->and($after->fields->forCode('scope_description')->mapped->field->values[3])->toBe('Concrete foundations and slab on grade.')
        ->and($after->deviations[0]->suggestedFrom)->toBe(3)
        ->and(Storage::disk('local')->exists("templates/{$before->id}/{$saved['documents'][3]['file']}"))->toBeTrue();
});

it('makes the next contract from the added one: compared with it, next number after it, its legal text the same', function () {
    $template = ($this->create)();
    $this->postJson('/ready/'.confirmedBayside($this, $template).'/add-to-template')->assertOk();
    $after = ($this->reload)($template);
    $inputs = BaysideJob::inputs($after, ['scope_contract_number' => 'NB-2026-047-SC-007', 'selling_company_name' => 'Gulf Coast Roofing Inc.', 'scope_retainage_percent' => '10']);

    $answer = $this->post("/templates/{$after->id}/ready", [
        'file' => new UploadedFile(BaysideJob::file($after, $inputs), 'contract.docx', null, null, true),
        'job' => json_encode(['values' => $inputs, 'confirmations' => [$after->fields->forCode('scope_retainage_percent')->id() => '10']]),
    ], ['Accept' => 'application/json'])->assertOk()->json();

    expect(collect($answer['checks'])->firstWhere('id', 'integrity')['ok'])->toBeTrue()
        ->and($answer['comparison']['terms'][0]['status'])->toBe('different')
        ->and($answer['comparison']['terms'][0]['previous'][0])->toMatchArray(['name' => 'Subcontract NB-2026-047-SC-006 - Bayside Concrete Co.docx', 'value' => 'five percent (5%)', 'latest' => true]);
    $number = $after->fields->forCode('scope_contract_number')->id();
    $this->postJson("/templates/{$after->id}/check", ['values' => [$number => 'NB-2026-047-SC-006']])
        ->assertJsonPath("fields.{$number}.ok", false);
});

it('keeps the uploaded contract as the reference when the added one has an earlier effective date', function () {
    $template = ($this->create)();
    $this->postJson('/ready/'.confirmedBayside($this, $template, ['contract_effective_date' => 'April 1, 2026']).'/add-to-template')->assertOk()->assertJsonPath('base', 1);
});

it('adds a contract once, and only after it is confirmed', function () {
    $template = ($this->create)();
    $token = confirmedBayside($this, $template);
    $second = confirmedBayside($this, $template);

    $this->postJson("/ready/{$token}/add-to-template")->assertOk();
    $this->postJson("/ready/{$token}/add-to-template")->assertOk()->assertJsonCount(4, 'documents');
    $this->postJson("/ready/{$second}/add-to-template")->assertStatus(409)->assertJsonPath('message', 'The template already has a contract with this subcontract number.');
    expect(Storage::disk('local')->files("templates/{$template->id}/sources"))->toHaveCount(4);

    $other = ($this->create)();
    $inputs = BaysideJob::inputs($other);
    $unconfirmed = $this->post("/templates/{$other->id}/ready", [
        'file' => new UploadedFile(BaysideJob::file($other, $inputs), 'contract.docx', null, null, true), 'job' => json_encode(['values' => $inputs]),
    ], ['Accept' => 'application/json'])->json('token');
    $this->postJson("/ready/{$unconfirmed}/add-to-template")->assertStatus(409);
});

it('takes an added contract out again, leaving the template as it was, and never an uploaded one', function () {
    $template = ($this->create)();
    $this->postJson('/ready/'.confirmedBayside($this, $template).'/add-to-template')->assertOk();

    $this->deleteJson("/templates/{$template->id}/files/0")->assertStatus(409);
    $this->deleteJson("/templates/{$template->id}/files/9")->assertNotFound();
    $this->deleteJson("/templates/{$template->id}/files/3")->assertOk()->assertJsonCount(3, 'documents')->assertJsonPath('base', 1);

    $after = ($this->reload)($template);
    expect($after->fields)->toEqual($template->fields)
        ->and($after->deviations)->toEqual($template->deviations)
        ->and($after->text)->toBe($template->text)
        ->and(Storage::disk('local')->files("templates/{$template->id}/sources"))->toHaveCount(3);
});

it('keeps the wording chosen, the flags and the decisions, with the added contract worded as chosen', function () {
    $template = ($this->create)([['path' => VariantContract::make(), 'name' => VariantContract::NAME]]);
    $before = $template->wording[0];
    $older = collect($before->variants)->search(fn ($v) => $v->text === VariantContract::VENUE) ?: 0;
    $chosen = collect($template->wording)->mapWithKeys(fn ($d) => [$d->row => $d->row === $before->row ? $older : 0])->all();
    $retainage = $template->fields->forCode('scope_retainage_percent')->id();
    $token = confirmedBayside($this, $template, wording: $chosen);
    $this->postJson("/templates/{$template->id}/standard", ['wording' => $chosen, 'flags' => [$before->row], 'decisions' => [$retainage => '5']])->assertOk();

    $this->postJson("/ready/{$token}/add-to-template")->assertOk();
    $after = ($this->reload)($template);
    $text = fn (StoredTemplate $t, int $row) => collect($t->wording)->firstWhere('row', $row)?->variants[$t->wordingChoices[$row]]->text;
    $saved = ($this->reload)($template);

    expect($after->wording)->toHaveCount(count($template->wording))
        ->and($after->wordingChoices)->toHaveCount(count($chosen))
        ->and($after->counselFlags)->toHaveCount(1)
        ->and($text($after, $after->counselFlags[0]))->toBe($before->variants[$older]->text)
        ->and($after->decisions[$after->fields->forCode('scope_retainage_percent')->id()]->value)->toBe('5')
        ->and(app(FillPlanBuilder::class)->build($saved, BaysideJob::inputs($saved, ['scope_contract_number' => 'NB-2026-047-SC-009']), $saved->wordingChoices)['problems'])->toBe([]);
});
