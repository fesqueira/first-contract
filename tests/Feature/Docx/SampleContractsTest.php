<?php

use App\Services\Contracts\SampleContracts;
use App\Services\Docx\Data\DocxDocument;
use App\Services\Docx\Data\Paragraph;
use App\Services\Docx\Data\StoryType;
use App\Services\Docx\DocxReader;

function readSample(string $name): DocxDocument
{
    return app(DocxReader::class)->read(app(SampleContracts::class)->path($name));
}

// Datasets are built before the application boots, so the folder is read directly.
dataset('samples', array_map('basename', glob(dirname(__DIR__, 3).'/resources/contracts/*.docx')));

it('lists the three sample contracts', function () {
    expect(app(SampleContracts::class)->names())->toBe([
        'subcontract-gulfstream-mechanical.docx',
        'subcontract-palmetto-drywall.docx',
        'subcontract-summit-ridge-electric.docx',
    ]);
});

it('only resolves names that are in the samples folder', function (string $name) {
    expect(app(SampleContracts::class)->path($name))->toBeNull();
})->with(['../.env', '/etc/passwd', 'missing.docx', 'subcontract-palmetto-drywall.docx/../x']);

it('reads the body, the header and the footer', function (string $name) {
    $document = readSample($name);

    expect($document->stories)->toHaveCount(3)
        ->and($document->body()->part)->toBe('word/document.xml')
        ->and($document->body()->paragraphs)->toHaveCount(49)
        ->and($document->headers()[0]->part)->toBe('word/header1.xml')
        ->and($document->headers()[0]->relationshipId)->toBe('rId9')
        ->and($document->footers()[0]->part)->toBe('word/footer1.xml')
        ->and($document->footers()[0]->relationshipId)->toBe('rId10');
})->with('samples');

it('resolves the section header and footer references', function (string $name) {
    $sections = readSample($name)->sections;

    expect($sections)->toHaveCount(1)
        ->and($sections[0]->differentFirstPage)->toBeFalse()
        ->and($sections[0]->headers)->toHaveCount(1)
        ->and($sections[0]->headers[0])->toMatchArray(['variant' => 'default', 'part' => 'word/header1.xml', 'inherited' => false, 'active' => true])
        ->and($sections[0]->footers[0])->toMatchArray(['variant' => 'default', 'part' => 'word/footer1.xml', 'active' => true]);
})->with('samples');

it('keeps every run position consistent with the paragraph text', function (string $name) {
    foreach (readSample($name)->stories as $story) {
        foreach ($story->paragraphs as $i => $paragraph) {
            expect($paragraph->index)->toBe($i);
            $offset = 0;
            foreach ($paragraph->runs as $j => $run) {
                expect($run->index)->toBe($j)
                    ->and($run->start)->toBe($offset)
                    ->and(mb_substr($paragraph->text, $run->start, $run->end - $run->start))->toBe($run->text);
                $offset = $run->end;
            }
            expect($offset)->toBe(mb_strlen($paragraph->text));
        }
    }
})->with('samples');

it('points every run at its w:r element in the XML', function (string $name) {
    $path = app(SampleContracts::class)->path($name);
    $zip = new ZipArchive;
    $zip->open($path);

    foreach (readSample($name)->stories as $story) {
        $dom = new DOMDocument;
        $dom->loadXML($zip->getFromName($story->part));
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('w', DocxReader::NS_W);

        foreach ($story->paragraphs as $paragraph) {
            expect($xpath->query($paragraph->nodePath)->item(0)?->localName)->toBe('p');
            foreach ($paragraph->runs as $run) {
                $node = $xpath->query($run->nodePath)->item(0);
                $written = implode('', array_map(fn ($t) => $t->textContent, iterator_to_array($xpath->query('w:t', $node))));
                expect($node->localName)->toBe('r')
                    ->and($written)->toBe(str_replace(["\t", "\n"], '', $run->text));
            }
        }
    }
    $zip->close();
})->with('samples');

it('flags the page number fields in the footer', function (string $name) {
    $runs = readSample($name)->footers()[0]->paragraphs[0]->runs;
    $fields = array_values(array_filter($runs, fn ($run) => $run->field !== null));

    expect(array_map(fn ($run) => [$run->field, $run->text], $fields))->toBe([['PAGE', '1'], ['NUMPAGES', '1']]);
})->with('samples');

it('locates table cells, so the header can be checked against the body table', function (string $name) {
    $document = readSample($name);
    $label = collect($document->body()->paragraphs)->first(fn (Paragraph $p) => $p->text === 'Subcontract Number');
    $value = collect($document->body()->paragraphs)->first(fn (Paragraph $p) => $p->cell?->table === 0 && $p->cell->row === $label->cell->row && $p->cell->cell === 1);

    expect($label->cell)->toMatchArray(['table' => 0, 'cell' => 0, 'depth' => 1])
        ->and($value->text)->toMatch('/^NB-2026-\d{3}-SC-\d{3}$/')
        ->and($document->headers()[0]->text())->toContain('Subcontract No. '.$value->text);
})->with('samples');

it('keeps values in their own runs', function () {
    $runs = readSample('subcontract-gulfstream-mechanical.docx')->body()->paragraphs[2]->runs;

    expect($runs[1]->text)->toBe('March 9, 2026')
        ->and($runs[1]->start)->toBe(69)
        ->and($runs[1]->nodePath)->toBe('/w:document/w:body/w:p[3]/w:r[2]')
        ->and(collect($runs)->firstWhere('text', 'Gulfstream Mechanical Services, Inc.')?->format->bold)->toBeTrue();
});

it('assigns stories their type', function () {
    $types = array_map(fn ($story) => $story->type, readSample('subcontract-palmetto-drywall.docx')->stories);

    expect($types)->toBe([StoryType::Body, StoryType::Header, StoryType::Footer]);
});
