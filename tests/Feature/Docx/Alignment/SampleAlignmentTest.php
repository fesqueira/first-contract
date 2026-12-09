<?php

/*
 * T11 specification on the three real sample contracts. They share one template and differ
 * only in values (names, dates, amounts, scope), so nothing should be missing or reworded.
 */

use App\Services\Contracts\SampleContracts;
use App\Services\Docx\Alignment\AlignedRow;
use App\Services\Docx\Alignment\Alignment;
use App\Services\Docx\Alignment\AlignmentStatus;
use App\Services\Docx\Alignment\ParagraphAligner;
use App\Services\Docx\Data\StoryType;
use App\Services\Docx\DocxReader;

beforeEach(function () {
    class_exists(ParagraphAligner::class) || $this->markTestSkipped('T11: paragraph alignment is not built yet.');

    $samples = app(SampleContracts::class);
    $this->documents = array_map(fn (string $name) => app(DocxReader::class)->read($samples->path($name)), $samples->names());
    $this->alignment = (new ParagraphAligner)->align($this->documents);
});

function sampleRow(Alignment $alignment, string $start, StoryType $story = StoryType::Body): AlignedRow
{
    foreach ($alignment->rows as $row) {
        if ($row->story === $story && str_starts_with($row->texts()[0] ?? '', $start)) {
            return $row;
        }
    }
    throw new RuntimeException("No {$story->value} row starts with “{$start}”.");
}

it('aligns every paragraph of the three samples, with nothing missing', function () {
    foreach ([StoryType::Body, StoryType::Header, StoryType::Footer] as $story) {
        $rows = array_values(array_filter($this->alignment->rows, fn ($row) => $row->story === $story));
        $nonEmpty = fn ($document) => count(array_filter(
            $story === StoryType::Body ? $document->body()->paragraphs : ($story === StoryType::Header ? $document->headers()[0]->paragraphs : $document->footers()[0]->paragraphs),
            fn ($p) => trim($p->text) !== '',
        ));

        foreach ($this->documents as $document) {
            expect($rows)->toHaveCount($nonEmpty($document));
        }
    }

    expect($this->alignment->rowsWith(AlignmentStatus::OnlyInSome))->toBe([]);
});

it('finds no wording differences between the samples', function () {
    expect($this->alignment->rowsWith(AlignmentStatus::WordingDiffers))->toBe([]);
});

it('marks exactly the rows whose text differs as values_differ', function () {
    foreach ($this->alignment->rows as $row) {
        $expected = count(array_unique($row->texts())) === 1 ? AlignmentStatus::Identical : AlignmentStatus::ValuesDiffer;
        expect($row->status)->toBe($expected, implode(' | ', $row->texts()));
    }
});

it('pairs the paragraphs that sit in the same place in each contract', function (string $start, string $status, ?string $heading) {
    $row = sampleRow($this->alignment, $start);

    expect($row->status->value)->toBe($status)
        ->and($row->heading)->toBe($heading)
        ->and(array_filter($row->paragraphs))->toHaveCount(3);
})->with([
    'title' => ['SUBCONTRACT AGREEMENT', 'identical', null],
    'scope name' => ['HVAC Work', 'values_differ', null],
    'parties' => ['This Subcontract Agreement', 'values_differ', null],
    'project table value' => ['Riverside Medical Office Building', 'values_differ', null],
    'subcontract number' => ['NB-2026-031-SC-022', 'values_differ', null],
    'scope clause' => ['1.1 Subcontractor shall furnish', 'values_differ', 'SCOPE OF WORK'],
    'scope description' => ['Heating, ventilation', 'values_differ', 'SCOPE OF WORK'],
    'contract documents' => ['1.2 The Work shall be performed', 'identical', 'SCOPE OF WORK'],
    'contract sum' => ['2.1 Contractor shall pay', 'values_differ', 'CONTRACT SUM'],
    'dates' => ['3.1 Subcontractor shall commence', 'values_differ', 'TIME'],
    'retainage' => ['4.1 Subcontractor shall submit', 'values_differ', 'PAYMENT'],
    'insurance heading' => ['ARTICLE 5. INSURANCE', 'identical', 'INSURANCE'],
    'indemnity' => ['6.1 To the fullest extent', 'identical', 'INDEMNIFICATION'],
    'notices' => ['7.1 Notices to Contractor', 'values_differ', 'NOTICES'],
    'governing law' => ['8.1 This Subcontract is governed', 'identical', 'GOVERNING LAW'],
    'signer name' => ['Name: Thomas J. Oyelaran', 'values_differ', 'GOVERNING LAW'],
    'subcontractor in capitals' => ['GULFSTREAM MECHANICAL SERVICES, INC.', 'values_differ', 'GOVERNING LAW'],
]);

it('aligns the header and the footer of the samples', function () {
    expect(sampleRow($this->alignment, 'NORTHGATE BUILDERS, INC.', StoryType::Header)->status)->toBe(AlignmentStatus::ValuesDiffer)
        ->and(sampleRow($this->alignment, 'NORTHGATE BUILDERS, INC.', StoryType::Header)->texts()[1])->toContain('NB-2026-047-SC-005')
        ->and(sampleRow($this->alignment, 'Gulfstream Mechanical Services, Inc.', StoryType::Footer)->texts()[2])->toStartWith('Summit Ridge Electric, LLC');
});
