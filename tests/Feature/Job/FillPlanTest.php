<?php

/*
 * T30 specification (server side): POST /templates/{id}/fill turns Renee's values into the edits the
 * browser makes in the reference contract with SuperDoc. Every edit says what must be there now
 * (expected), so the browser never writes over anything else.
 */

use App\Services\Contracts\SampleContracts;
use App\Services\Templates\TemplateCreator;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BaysideJob;
use Tests\Support\VariantContract;

beforeEach(function () {
    Storage::fake('local');
    $samples = app(SampleContracts::class);
    $this->files = array_map(fn (string $n) => ['path' => $samples->path($n), 'name' => $n], $samples->names());
});

it('plans every place of every value in the reference contract (37 places, less the 7 of Northgate’s own details), each with the text that must be there now', function () {
    $template = app(TemplateCreator::class)->create('Subcontracts', $this->files, useAi: false);

    $plan = $this->postJson("/templates/{$template->id}/fill", ['values' => BaysideJob::inputs($template)])->assertOk()->json();
    $edits = collect($plan['edits']);
    $name = $template->fields->forCode('selling_company_name')->id();
    $amount = $template->fields->forCode('scope_amount')->id();

    expect($plan['problems'])->toBe([])
        ->and($edits)->toHaveCount(30)
        ->and($edits->pluck('expected')->all())->not->toContain('Northgate Builders, Inc.', 'Daniel R. Whitaker')
        ->and($edits->where('field', $name)->pluck('text')->all())->toBe(['Bayside Concrete Co.', 'Bayside Concrete Co.', 'BAYSIDE CONCRETE CO.', 'Bayside Concrete Co.'])
        ->and($edits->where('field', $name)->pluck('expected')->unique()->values()->all())->toBe(['Palmetto Drywall & Framing Co.', 'PALMETTO DRYWALL & FRAMING CO.'])
        ->and($edits->where('field', $amount)->pluck('text')->all())->toContain('$638,000.00', 'Six Hundred Thirty-Eight Thousand and 00/100 Dollars')
        ->and($edits->firstWhere('part', 'word/header1.xml'))->toMatchArray(['expected' => 'NB-2026-047-SC-005', 'text' => 'NB-2026-047-SC-006', 'start' => 42, 'end' => 60])
        ->and($edits->firstWhere('part', 'word/header1.xml')['ref'])->not->toBeNull()
        ->and($edits->firstWhere('part', 'word/document.xml')['ref'])->toBeNull();
});

it('plans nothing while a value is missing or unreadable, and says why', function () {
    $template = app(TemplateCreator::class)->create('Subcontracts', $this->files, useAi: false);
    $inputs = BaysideJob::inputs($template);
    $inputs[$template->fields->forCode('project_estimated_end_date')->id()] = 'late November';
    unset($inputs[$template->fields->forCode('scope_retainage_percent')->id()]);

    $this->postJson("/templates/{$template->id}/fill", ['values' => $inputs])
        ->assertUnprocessable()
        ->assertJsonPath('edits', [])
        ->assertJsonPath('problems', [
            'Completion Date: Write a date, for example July 13, 2026 or 7/13/2026.',
            'Retainage: Missing.',
        ]);
});

it('replaces a clause whose chosen wording differs from the reference contract', function () {
    $template = app(TemplateCreator::class)->create('Subcontracts', [...$this->files, ['path' => VariantContract::make(), 'name' => VariantContract::NAME]], useAi: false);
    $row = $template->wording[0]->row;

    $kept = collect($this->postJson("/templates/{$template->id}/fill", ['values' => BaysideJob::inputs($template), 'wording' => [$row => 0]])->json('edits'));
    $changed = collect($this->postJson("/templates/{$template->id}/fill", ['values' => BaysideJob::inputs($template), 'wording' => [$row => 1]])->json('edits'));

    expect($kept->where('kind', 'clause'))->toHaveCount(0)
        ->and($changed->where('kind', 'clause')->values()->all())->toBe([[
            'kind' => 'clause', 'field' => null, 'label' => 'GOVERNING LAW', 'text' => VariantContract::ARBITRATION, 'expected' => VariantContract::VENUE,
            'part' => 'word/document.xml', 'ref' => null, 'paragraph' => 35, 'start' => 0, 'end' => mb_strlen(VariantContract::VENUE),
        ]]);
});

it('adds a clause the reference contract lacks, copied with its formatting from the contract that has it, after the clause it follows', function () {
    $template = app(TemplateCreator::class)->create('Subcontracts', [...$this->files, ['path' => VariantContract::make(reworded: false, extraClause: true), 'name' => VariantContract::NAME]], useAi: false);
    $difference = collect($template->wording)->firstWhere('kind', 'added_or_removed');
    $with = collect($difference->variants)->search(fn ($v) => $v->text === VariantContract::EXTRA_CLAUSE);

    $edits = collect($this->postJson("/templates/{$template->id}/fill", ['values' => BaysideJob::inputs($template), 'wording' => [$difference->row => $with]])->assertOk()->json('edits'));
    $added = $edits->firstWhere('kind', 'clause_add');

    expect($difference->anchors[$template->base])->toBe(35)
        ->and($added)->toMatchArray([
            'text' => VariantContract::EXTRA_CLAUSE, 'expected' => VariantContract::VENUE, 'part' => 'word/document.xml',
            'paragraph' => 35, 'placement' => 'after', 'source' => VariantContract::NAME,
        ])
        ->and($added['ooxml'])->toStartWith('<w:p>')->toContain('<w:spacing w:after="120"/>', '<w:sz w:val="22"/>', VariantContract::EXTRA_CLAUSE)
        ->not->toContain('paraId', 'rsid')
        ->and($added['namespaces']['w'])->toBe('http://schemas.openxmlformats.org/wordprocessingml/2006/main');
});

it('removes a clause of the reference contract when the chosen wording leaves it out', function () {
    $template = app(TemplateCreator::class)->create('Subcontracts', [...$this->files, ['path' => VariantContract::make('June 1, 2026', reworded: false, extraClause: true), 'name' => VariantContract::NAME]], useAi: false);
    $difference = collect($template->wording)->firstWhere('kind', 'added_or_removed');
    $without = collect($difference->variants)->search(fn ($v) => $v->text === null);

    $edits = collect($this->postJson("/templates/{$template->id}/fill", ['values' => BaysideJob::inputs($template), 'wording' => [$difference->row => $without]])->assertOk()->json('edits'));

    expect($template->documents[$template->base]['name'])->toBe(VariantContract::NAME)
        ->and($edits->where('kind', 'clause_remove')->values()->all())->toBe([[
            'kind' => 'clause_remove', 'field' => null, 'label' => 'GOVERNING LAW', 'text' => '', 'expected' => VariantContract::EXTRA_CLAUSE,
            'part' => 'word/document.xml', 'ref' => null, 'paragraph' => 36, 'start' => 0, 'end' => mb_strlen(VariantContract::EXTRA_CLAUSE),
        ]]);
});
