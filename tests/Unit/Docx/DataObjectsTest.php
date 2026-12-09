<?php

use App\Services\Docx\Data\DocxDocument;
use App\Services\Docx\Data\HeaderFooterReference;
use App\Services\Docx\Data\Paragraph;
use App\Services\Docx\Data\Run;
use App\Services\Docx\Data\RunFormat;
use App\Services\Docx\Data\Section;
use App\Services\Docx\Data\Story;
use App\Services\Docx\Data\StoryType;
use App\Services\Docx\Data\TableCellLocation;

function paragraph(int $index, string $text): Paragraph
{
    return new Paragraph($index, $text, [], '/w:document/w:body/w:p['.($index + 1).']');
}

function sampleDocument(): DocxDocument
{
    return new DocxDocument('a.docx', [
        new Story(StoryType::Body, 'word/document.xml', [paragraph(0, 'One'), paragraph(1, ''), paragraph(2, 'Three')]),
        new Story(StoryType::Header, 'word/header1.xml', [paragraph(0, 'Head')], 'rId1'),
        new Story(StoryType::Footer, 'word/footer1.xml', [paragraph(0, 'Foot')], 'rId2'),
        new Story(StoryType::Header, 'word/header2.xml', [paragraph(0, 'First page')], 'rId3'),
    ], [], false);
}

it('joins a story’s paragraphs with line breaks, keeping empty ones', function () {
    expect(sampleDocument()->body()->text())->toBe("One\n\nThree")
        ->and((new Story(StoryType::Body, 'word/document.xml', []))->text())->toBe('');
});

it('gives the body, the headers and the footers', function () {
    $document = sampleDocument();

    expect($document->body()->part)->toBe('word/document.xml')
        ->and(array_map(fn ($s) => $s->part, $document->headers()))->toBe(['word/header1.xml', 'word/header2.xml'])
        ->and(array_map(fn ($s) => $s->part, $document->footers()))->toBe(['word/footer1.xml']);
});

it('finds a story by part', function () {
    expect(sampleDocument()->story('word/header2.xml')?->text())->toBe('First page')
        ->and(sampleDocument()->story('word/header9.xml'))->toBeNull();
});

it('serializes to the JSON shape the frontend reads', function () {
    $run = new Run(0, 'Hi', 0, 2, new RunFormat(bold: true, size: 10.5), '/w:document/w:body/w:p[1]/w:r[1]', 'PAGE', true);
    $paragraph = new Paragraph(0, 'Hi', [$run], '/w:document/w:body/w:p[1]', 'Normal', new TableCellLocation(0, 1, 2, 1), 0, 3, 1, false);
    $reference = new HeaderFooterReference(StoryType::Header, 'first', 'rId1', 'word/header1.xml', true, false);
    $document = new DocxDocument('a.docx', [new Story(StoryType::Body, 'word/document.xml', [$paragraph])], [new Section(0, true, [$reference], [])], true);

    expect(json_decode(json_encode($document), true))->toBe([
        'name' => 'a.docx',
        'stories' => [[
            'type' => 'body',
            'part' => 'word/document.xml',
            'paragraphs' => [[
                'index' => 0,
                'text' => 'Hi',
                'runs' => [[
                    'index' => 0, 'text' => 'Hi', 'start' => 0, 'end' => 2,
                    'format' => [
                        'bold' => true, 'italic' => false, 'underline' => false, 'strike' => false, 'caps' => false, 'smallCaps' => false,
                        'size' => 10.5, 'font' => null, 'color' => null, 'highlight' => null, 'styleId' => null,
                    ],
                    'nodePath' => '/w:document/w:body/w:p[1]/w:r[1]', 'field' => 'PAGE', 'inserted' => true,
                ]],
                'nodePath' => '/w:document/w:body/w:p[1]',
                'styleId' => 'Normal',
                'cell' => ['table' => 0, 'row' => 1, 'cell' => 2, 'depth' => 1],
                'section' => 0, 'numberingId' => 3, 'numberingLevel' => 1, 'inTextbox' => false,
            ]],
            'relationshipId' => null,
        ]],
        'sections' => [[
            'index' => 0,
            'differentFirstPage' => true,
            'headers' => [['kind' => 'header', 'variant' => 'first', 'relationshipId' => 'rId1', 'part' => 'word/header1.xml', 'inherited' => true, 'active' => false]],
            'footers' => [],
        ]],
        'differentEvenPages' => true,
    ]);
});
