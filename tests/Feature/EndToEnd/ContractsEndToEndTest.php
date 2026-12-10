<?php

/*
 * T1A: the whole product on the three sample contracts, plus a made-up fourth contract with a reworded
 * clause (Tests\Support\VariantContract), from the uploaded files to a saved template and a filled
 * contract. Each stage has its own tests; these check that the stages work together, and how a clause
 * worded differently is handled.
 *
 * What must hold
 *   1. The samples make one template: no odd file, no contradiction, no wording difference, only the
 *      retainage (10%, 5%, 10%) needs a decision, suggested from the most recent contract (5%).
 *   2. A reworded clause does not break the alignment or the fields: the variant brings the same fields,
 *      its own values are read, and the clause is listed as a wording difference, never as a field.
 *   3. The suggested wording is the most recent contract's, whichever contract that is.
 *   4. A wording must be chosen for every clause that differs; the choice is not made for the person.
 *   5. A clause found only in some contracts is listed too; most recent contract's version first.
 *   6. All of it survives being saved and read back as a template.
 */

use App\Services\Contracts\SampleContracts;
use App\Services\Docx\Data\DocxDocument;
use App\Services\Docx\DocxReader;
use App\Services\Formats\FillPlanner;
use App\Services\Formats\FormattedSet;
use App\Services\Formats\InputParser;
use App\Services\Templates\ContractAnalyzer;
use App\Services\Templates\TemplateAnalysis;
use App\Services\Templates\TemplateCreator;
use App\Services\Templates\TemplateRepository;
use App\Services\Wording\WordingCheck;
use App\Services\Wording\WordingDifference;
use Illuminate\Support\Facades\Storage;
use Tests\Support\VariantContract;

/** @return list<array{path: string, name: string}> the three samples (Gulfstream, Palmetto, Summit Ridge), plus the variant when given */
function contractFiles(?string $variant = null): array
{
    $samples = app(SampleContracts::class);
    $files = array_map(fn (string $name) => ['path' => $samples->path($name), 'name' => $name], $samples->names());

    return $variant === null ? $files : [...$files, ['path' => $variant, 'name' => VariantContract::NAME]];
}

function analyseFiles(array $files): TemplateAnalysis
{
    return app(ContractAnalyzer::class)->analyse(array_map(fn (array $f): DocxDocument => app(DocxReader::class)->read($f['path'], $f['name']), $files), useAi: false);
}

/** @return array<string, string|null> catalog code => value in one document, for the fields a person fills */
function valuesIn(FormattedSet $set, int $document): array
{
    $values = [];
    foreach ($set->primaries() as $field) {
        $values[$field->mapped->code ?? $field->id()] = $field->mapped->field->values[$document];
    }

    return $values;
}

beforeEach(fn () => Storage::fake('local'));

describe('the three sample contracts', function () {
    beforeEach(fn () => $this->analysis = analyseFiles(contractFiles()));

    it('make one clean template whose reference is the May contract', function () {
        $a = $this->analysis;

        expect($a->documents)->toHaveCount(3)
            ->and($a->base())->toBe(1)
            ->and($a->recency->dates)->toBe(['2026-03-09', '2026-05-11', '2026-03-02'])
            ->and($a->oddFiles)->toBe([])
            ->and($a->divergences)->toBe([])
            ->and($a->wording)->toBe([])
            ->and($a->mapping->source->value)->toBe('rules');
    });

    it('find every value a person fills, from the right contract', function () {
        $palmetto = valuesIn($this->analysis->fields, 1);

        expect($palmetto)->toMatchArray([
            'selling_company_name' => 'Palmetto Drywall & Framing Co.',
            'contract_effective_date' => 'May 11, 2026',
            'scope_retainage_percent' => 'five percent (5%)',
        ])->and(array_filter(array_keys($palmetto), fn ($code) => str_starts_with($code, 'F')))->toBe([]);
    });

    it('ask for one decision only: the retainage, suggested from the most recent contract', function () {
        $deviations = $this->analysis->deviations;

        expect($deviations)->toHaveCount(1)
            ->and($deviations[0]->code)->toBe('scope_retainage_percent')
            ->and($deviations[0]->suggestedFrom)->toBe(1)
            ->and($deviations[0]->suggestion->value)->toBe('5');
    });

    it('fill a new contract from the saved template, every place readable back', function () {
        $template = app(TemplateCreator::class)->create('Subcontracts', contractFiles(), useAi: false);
        $set = app(TemplateRepository::class)->find($template->id)->fields;

        $values = [];
        foreach ($set->primaries() as $field) {
            $typed = ['selling_company_name' => 'Bayside Concrete Co.', 'scope_amount' => '$638,000', 'contract_effective_date' => 'July 1, 2026'][$field->mapped->code] ?? null;
            $values[$field->id()] = $typed === null ? $field->values[1] : (new InputParser)->parse($field->kind, $typed);
        }
        $plan = (new FillPlanner)->plan($set, $values);
        $written = array_column(array_map(fn ($fill) => ['t' => $fill->text], $plan->fills), 't');

        expect($plan->problems)->toBe([])
            ->and($plan->fills)->toHaveCount(37)
            ->and($written)->toContain('Bayside Concrete Co.', 'BAYSIDE CONCRETE CO.', 'July 1, 2026', '07/01/2026', '$638,000.00', 'Six Hundred Thirty-Eight Thousand and 00/100 Dollars');
    });
});

describe('a fourth contract with a reworded clause', function () {
    beforeEach(fn () => $this->analysis = analyseFiles(contractFiles(VariantContract::make())));

    it('is not taken for an odd file and contradicts nothing', function () {
        expect($this->analysis->oddFiles)->toBe([])
            ->and($this->analysis->divergences)->toBe([]);
    });

    it('keeps the same fields, and reads its own values', function () {
        $samplesOnly = analyseFiles(contractFiles());
        $codes = fn (FormattedSet $set) => array_map(fn ($f) => $f->mapped->code, $set->fields);

        expect($codes($this->analysis->fields))->toBe($codes($samplesOnly->fields))
            ->and(valuesIn($this->analysis->fields, 3))->toMatchArray([
                'selling_company_name' => 'Coastal Line Plumbing, Inc.',
                'selling_company_default_signer_name' => 'James T. Okafor',
                'selling_company_license_number' => 'CFC1429913',
                'scope_contract_number' => 'NB-2026-031-SC-009',
                'contract_effective_date' => 'February 16, 2026',
            ]);
    });

    it('lists the clause as reworded, word for word, and suggests the most recent contract’s wording', function () {
        $wording = $this->analysis->wording;

        expect($wording)->toHaveCount(1)
            ->and($wording[0]->kind)->toBe(WordingDifference::REWORDED)
            ->and($wording[0]->heading)->toBe('GOVERNING LAW')
            ->and(array_map(fn ($v) => [$v->text, $v->documents], $wording[0]->variants))->toBe([
                [VariantContract::VENUE, [1, 0, 2]],
                [VariantContract::ARBITRATION, [3]],
            ])
            ->and($wording[0]->suggested)->toBe(0);
    });

    it('never turns the reworded clause into a field', function () {
        $values = array_merge(...array_map(fn ($f) => $f->mapped->field->values, $this->analysis->fields->fields));

        expect(array_filter($values, fn (string $v) => str_contains($v, 'arbitration') || str_contains($v, 'Venue')))->toBe([]);
    });

    it('waits for the person to choose the wording', function () {
        $row = $this->analysis->wording[0]->row;
        $check = new WordingCheck;

        expect($check->problems($this->analysis->wording, []))->toBe(['A clause in GOVERNING LAW is worded differently in your contracts: choose the wording.'])
            ->and($check->problems($this->analysis->wording, [$row => 1]))->toBe([]);
    });

    it('keeps the difference when saved as a template, and the approved text uses the reference’s wording', function () {
        $saved = app(TemplateCreator::class)->create('Subcontracts', contractFiles(VariantContract::make()), useAi: false);
        $template = app(TemplateRepository::class)->find($saved->id);
        $text = array_column($template->text, 'text');

        expect($template->wording)->toEqual($this->analysis->wording)
            ->and($template->documents[3]['date'])->toBe('2026-02-16')
            ->and($text)->toContain(VariantContract::VENUE)
            ->and($text)->not->toContain(VariantContract::ARBITRATION);
    });
});

it('suggests the reworded clause when its contract is the most recent, and takes it as the reference', function () {
    $analysis = analyseFiles(contractFiles(VariantContract::make('June 1, 2026')));
    $wording = $analysis->wording[0];

    expect($analysis->base())->toBe(3)
        ->and($wording->variants[$wording->suggested]->text)->toBe(VariantContract::ARBITRATION)
        ->and($wording->variants[$wording->suggested]->documents)->toBe([3])
        ->and($analysis->deviations[0]->suggestedFrom)->toBe(3)
        ->and($analysis->deviations[0]->suggestion->value)->toBe('10')
        ->and($analysis->suggestedName())->toBe('Subcontract Agreement');
});

it('lists a clause that only the fourth contract has', function () {
    $analysis = analyseFiles(contractFiles(VariantContract::make(reworded: false, extraClause: true)));

    expect($analysis->wording)->toHaveCount(1)
        ->and($analysis->wording[0]->kind)->toBe(WordingDifference::ADDED_OR_REMOVED)
        ->and(array_map(fn ($v) => [$v->text, $v->documents], $analysis->wording[0]->variants))->toBe([
            [null, [1, 0, 2]],
            [VariantContract::EXTRA_CLAUSE, [3]],
        ])
        ->and($analysis->wording[0]->suggested)->toBe(0);
});
