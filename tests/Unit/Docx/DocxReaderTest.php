<?php

use App\Services\Docx\Data\DocxDocument;
use App\Services\Docx\DocxReader;
use App\Services\Docx\InvalidDocxException;
use Tests\Support\DocxBuilder;

function readBody(string $bodyXml): DocxDocument
{
    return (new DocxReader)->read(DocxBuilder::withBody($bodyXml), 'test.docx');
}

/** @return list<string> */
function paragraphTexts(DocxDocument $document): array
{
    return array_map(fn ($p) => $p->text, $document->body()->paragraphs);
}

describe('visible text', function () {
    it('leaves out tracked deletions and flags tracked insertions', function () {
        $paragraph = readBody('<w:p><w:r><w:t xml:space="preserve">Retainage of </w:t></w:r>'
            .'<w:del w:id="1" w:author="A"><w:r><w:delText>ten</w:delText></w:r></w:del>'
            .'<w:ins w:id="2" w:author="A"><w:r><w:t>five</w:t></w:r></w:ins>'
            .'<w:r><w:t xml:space="preserve"> percent</w:t></w:r></w:p>')->body()->paragraphs[0];

        expect($paragraph->text)->toBe('Retainage of five percent')
            ->and(array_map(fn ($r) => [$r->text, $r->inserted], $paragraph->runs))->toBe([
                ['Retainage of ', false], ['five', true], [' percent', false],
            ]);
    });

    it('reads runs inside links, content controls, smart tags and simple fields', function () {
        $document = readBody('<w:p><w:hyperlink r:id="rId5"><w:r><w:t>Link</w:t></w:r></w:hyperlink>'
            .'<w:sdt><w:sdtContent><w:r><w:t xml:space="preserve"> control</w:t></w:r></w:sdtContent></w:sdt>'
            .'<w:smartTag w:element="date"><w:r><w:t xml:space="preserve"> tag </w:t></w:r></w:smartTag>'
            .'<w:fldSimple w:instr=" DATE \@ &quot;MMMM d, yyyy&quot; "><w:r><w:t>March 9, 2026</w:t></w:r></w:fldSimple></w:p>'
            .'<w:sdt><w:sdtContent><w:p><w:r><w:t>Block control</w:t></w:r></w:p></w:sdtContent></w:sdt>');

        expect(paragraphTexts($document))->toBe(['Link control tag March 9, 2026', 'Block control'])
            ->and($document->body()->paragraphs[0]->runs[3]->field)->toBe('DATE \@ "MMMM d, yyyy"');
    });

    it('turns tabs, breaks, symbols and non-breaking hyphens into characters', function () {
        $paragraph = readBody('<w:p><w:r><w:t>A</w:t><w:tab/><w:t>B</w:t><w:br/><w:t>C</w:t>'
            .'<w:noBreakHyphen/><w:sym w:font="Symbol" w:char="00A7"/></w:r></w:p>')->body()->paragraphs[0];

        expect($paragraph->text)->toBe("A\tB\nC-§")
            ->and($paragraph->runs)->toHaveCount(1);
    });

    it('shows a complex field result and hides its instruction, across runs', function () {
        $paragraph = readBody('<w:p><w:r><w:t xml:space="preserve">Page </w:t></w:r>'
            .'<w:r><w:fldChar w:fldCharType="begin"/></w:r>'
            .'<w:r><w:instrText xml:space="preserve"> PAGE </w:instrText></w:r>'
            .'<w:r><w:fldChar w:fldCharType="separate"/></w:r>'
            .'<w:r><w:t>3</w:t></w:r>'
            .'<w:r><w:fldChar w:fldCharType="end"/></w:r>'
            .'<w:r><w:t xml:space="preserve"> of 9</w:t></w:r></w:p>')->body()->paragraphs[0];

        expect($paragraph->text)->toBe('Page 3 of 9')
            ->and(array_map(fn ($r) => [$r->text, $r->field], $paragraph->runs))->toBe([
                ['Page ', null], ['3', 'PAGE'], [' of 9', null],
            ])
            ->and($paragraph->runs[1]->nodePath)->toBe('/w:document/w:body/w:p/w:r[5]');
    });

    it('leaves out hidden text and reads direct formatting', function () {
        $runs = readBody('<w:p>'
            .'<w:r><w:rPr><w:b/><w:caps/><w:sz w:val="20"/><w:rFonts w:ascii="Calibri"/></w:rPr><w:t>bold caps</w:t></w:r>'
            .'<w:r><w:rPr><w:vanish/></w:rPr><w:t>secret</w:t></w:r>'
            .'<w:r><w:rPr><w:b w:val="0"/><w:i w:val="true"/><w:u w:val="single"/></w:rPr><w:t> plain</w:t></w:r>'
            .'</w:p>')->body()->paragraphs[0]->runs;

        expect($runs)->toHaveCount(2)
            ->and($runs[0]->format)->toMatchArray(['bold' => true, 'caps' => true, 'size' => 10.0, 'font' => 'Calibri', 'italic' => false])
            ->and($runs[1]->format)->toMatchArray(['bold' => false, 'italic' => true, 'underline' => true])
            ->and($runs[1]->start)->toBe(9);
    });

    it('counts offsets in characters, not bytes', function () {
        $runs = readBody('<w:p><w:r><w:t>Cláusula “única”</w:t></w:r><w:r><w:t xml:space="preserve"> – fim</w:t></w:r></w:p>')
            ->body()->paragraphs[0]->runs;

        expect([$runs[0]->start, $runs[0]->end, $runs[1]->start, $runs[1]->end])->toBe([0, 16, 16, 22]);
    });

    it('keeps empty paragraphs so positions match the document', function () {
        expect(paragraphTexts(readBody('<w:p><w:r><w:t>One</w:t></w:r></w:p><w:p/><w:p><w:r/></w:p><w:p><w:r><w:t>Two</w:t></w:r></w:p>')))
            ->toBe(['One', '', '', 'Two']);
    });

    it('reads text box content once, even with a fallback copy', function () {
        $box = fn () => '<w:txbxContent><w:p><w:r><w:t>Boxed</w:t></w:r></w:p></w:txbxContent>';
        $document = readBody('<w:p><w:r><w:t>Before</w:t></w:r><w:r><mc:AlternateContent>'
            .'<mc:Choice Requires="wps"><w:drawing><wps:txbx>'.$box().'</wps:txbx></w:drawing></mc:Choice>'
            .'<mc:Fallback><w:pict><v:textbox>'.$box().'</v:textbox></w:pict></mc:Fallback>'
            .'</mc:AlternateContent></w:r></w:p>');

        expect(paragraphTexts($document))->toBe(['Before', 'Boxed'])
            ->and($document->body()->paragraphs[1]->inTextbox)->toBeTrue()
            ->and($document->body()->paragraphs[0]->inTextbox)->toBeFalse();
    });
});

describe('structure', function () {
    it('locates cells in nested tables', function () {
        $cell = fn (string $text) => '<w:tc><w:p><w:r><w:t>'.$text.'</w:t></w:r></w:p></w:tc>';
        $paragraphs = readBody('<w:tbl><w:tr>'.$cell('A1').$cell('B1').'</w:tr><w:tr>'.$cell('A2')
            .'<w:tc><w:tbl><w:tr>'.$cell('inner').'</w:tr></w:tbl><w:p/></w:tc></w:tr></w:tbl>')->body()->paragraphs;

        $locations = array_map(fn ($p) => [$p->text, $p->cell?->table, $p->cell?->row, $p->cell?->cell, $p->cell?->depth], $paragraphs);
        expect($locations)->toBe([
            ['A1', 0, 0, 0, 1], ['B1', 0, 0, 1, 1], ['A2', 0, 1, 0, 1], ['inner', 1, 0, 0, 2], ['', 0, 1, 1, 1],
        ]);
    });

    it('keeps the style and list numbering of a paragraph', function () {
        $paragraph = readBody('<w:p><w:pPr><w:pStyle w:val="Heading1"/><w:numPr><w:ilvl w:val="1"/><w:numId w:val="4"/></w:numPr></w:pPr>'
            .'<w:r><w:t>Scope of work</w:t></w:r></w:p>')->body()->paragraphs[0];

        expect([$paragraph->styleId, $paragraph->numberingId, $paragraph->numberingLevel])->toBe(['Heading1', 4, 1]);
    });

    it('reads every header and footer the sections use, with inheritance and variants', function () {
        $path = DocxBuilder::make([
            'word/document.xml' => DocxBuilder::document(
                '<w:p><w:r><w:t>Section one</w:t></w:r></w:p>'
                .'<w:p><w:pPr><w:sectPr><w:headerReference w:type="default" r:id="rIdH1"/><w:footerReference w:type="default" r:id="rIdF1"/></w:sectPr></w:pPr></w:p>'
                .'<w:p><w:r><w:t>Section two</w:t></w:r></w:p>'
                .'<w:sectPr><w:headerReference w:type="first" r:id="rIdH2"/><w:footerReference w:type="even" r:id="rIdF2"/><w:titlePg/></w:sectPr>'
            ),
            'word/_rels/document.xml.rels' => DocxBuilder::relationships([
                'rIdH1' => ['header', 'header1.xml'], 'rIdH2' => ['header', 'header2.xml'],
                'rIdF1' => ['footer', 'footer1.xml'], 'rIdF2' => ['footer', '/word/footer2.xml'],
                'rIdS' => ['settings', 'settings.xml'],
            ]),
            'word/settings.xml' => DocxBuilder::header('<w:evenAndOddHeaders/>', 'settings'),
            'word/header1.xml' => DocxBuilder::header('<w:p><w:r><w:t>Default header</w:t></w:r></w:p>'),
            'word/header2.xml' => DocxBuilder::header('<w:p><w:r><w:t>First page header</w:t></w:r></w:p>'),
            'word/footer1.xml' => DocxBuilder::header('<w:p><w:r><w:t>Default footer</w:t></w:r></w:p>', 'ftr'),
            'word/footer2.xml' => DocxBuilder::header('<w:p><w:r><w:t>Even footer</w:t></w:r></w:p>', 'ftr'),
        ]);
        $document = (new DocxReader)->read($path);

        $refs = fn (int $section) => array_map(
            fn ($ref) => [$ref->kind->value, $ref->variant, $ref->part, $ref->inherited, $ref->active],
            [...$document->sections[$section]->headers, ...$document->sections[$section]->footers],
        );

        expect($document->differentEvenPages)->toBeTrue()
            ->and($refs(0))->toBe([
                ['header', 'default', 'word/header1.xml', false, true],
                ['footer', 'default', 'word/footer1.xml', false, true],
            ])
            ->and($document->sections[1]->differentFirstPage)->toBeTrue()
            ->and($refs(1))->toBe([
                ['header', 'default', 'word/header1.xml', true, true],
                ['header', 'first', 'word/header2.xml', false, true],
                ['footer', 'default', 'word/footer1.xml', true, true],
                ['footer', 'even', 'word/footer2.xml', false, true],
            ])
            ->and(array_map(fn ($s) => [$s->type->value, $s->part, $s->text()], $document->stories))->toBe([
                ['body', 'word/document.xml', "Section one\n\nSection two"],
                ['header', 'word/header1.xml', 'Default header'],
                ['footer', 'word/footer1.xml', 'Default footer'],
                ['header', 'word/header2.xml', 'First page header'],
                ['footer', 'word/footer2.xml', 'Even footer'],
            ])
            ->and(array_map(fn ($p) => $p->section, $document->body()->paragraphs))->toBe([0, 0, 1]);
    });

    it('marks first-page headers as not shown when the section has no different first page', function () {
        $path = DocxBuilder::make([
            'word/document.xml' => DocxBuilder::document('<w:p/><w:sectPr><w:headerReference w:type="first" r:id="rId1"/></w:sectPr>'),
            'word/_rels/document.xml.rels' => DocxBuilder::relationships(['rId1' => ['header', 'header1.xml']]),
            'word/header1.xml' => DocxBuilder::header('<w:p><w:r><w:t>Unused</w:t></w:r></w:p>'),
        ]);

        expect((new DocxReader)->read($path)->sections[0]->headers[0]->active)->toBeFalse();
    });
});

describe('files that cannot be read', function () {
    function expectRejected(string $path, string $message): void
    {
        expect(fn () => (new DocxReader)->read($path, 'contract.docx'))
            ->toThrow(InvalidDocxException::class, $message);
    }

    function tempFile(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'docx');
        file_put_contents($path, $content);

        return $path;
    }

    it('rejects a missing file', fn () => expectRejected('/nonexistent/contract.docx', 'could not be opened'));

    it('rejects a file that is not a ZIP', fn () => expectRejected(tempFile('plain text'), 'is not a Word document'));

    it('explains password-protected and old .doc files', fn () => expectRejected(
        tempFile("\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1".str_repeat("\0", 100)), 'password-protected or in the old .doc format',
    ));

    it('rejects a ZIP without a Word document', fn () => expectRejected(
        DocxBuilder::make(['xl/workbook.xml' => '<workbook/>', '_rels/.rels' => DocxBuilder::relationships(['rId1' => ['officeDocument', 'xl/workbook.xml']])]),
        'is not a Word document',
    ));

    it('rejects a document whose root is not WordprocessingML', fn () => expectRejected(
        DocxBuilder::make(['word/document.xml' => '<?xml version="1.0"?><document><body/></document>']),
        'is not a Word document',
    ));

    it('explains Strict Open XML files', fn () => expectRejected(
        DocxBuilder::make(['word/document.xml' => '<w:document xmlns:w="http://purl.oclc.org/ooxml/wordprocessingml/main"><w:body/></w:document>']),
        'Strict Open XML',
    ));

    it('rejects damaged XML', fn () => expectRejected(
        DocxBuilder::make(['word/document.xml' => '<w:document xmlns:w="'.DocxReader::NS_W.'"><w:body><w:p>']),
        'is damaged (word/document.xml',
    ));

    it('refuses XML with a DOCTYPE (entity expansion)', fn () => expectRejected(
        DocxBuilder::make(['word/document.xml' => '<?xml version="1.0"?><!DOCTYPE x [<!ENTITY a "aaaa">]>'.DocxBuilder::document('<w:p><w:r><w:t>&a;</w:t></w:r></w:p>')]),
        'is damaged',
    ));

    it('rejects a header reference with no matching part', fn () => expectRejected(
        DocxBuilder::make(['word/document.xml' => DocxBuilder::document('<w:p/><w:sectPr><w:headerReference w:type="default" r:id="rId9"/></w:sectPr>')]),
        'is damaged (header rId9 cannot be read)',
    ));

    it('does not follow relationship targets outside the package', fn () => expectRejected(
        DocxBuilder::make([
            'word/document.xml' => DocxBuilder::document('<w:p/><w:sectPr><w:headerReference w:type="default" r:id="rId1"/></w:sectPr>'),
            'word/_rels/document.xml.rels' => DocxBuilder::relationships(['rId1' => ['header', '../../../etc/passwd']]),
        ]),
        'is damaged (header rId1 cannot be read)',
    ));

    it('rejects files over the size limit', function () {
        $path = DocxBuilder::withBody('<w:p><w:r><w:t>'.str_repeat('x', 2000).'</w:t></w:r></w:p>');

        expect(fn () => (new DocxReader(maxFileBytes: 100))->read($path, 'big.docx'))
            ->toThrow(InvalidDocxException::class, '“big.docx” is larger than');
    });
});

describe('more of the format', function () {
    it('uses the file name unless a display name is given', function () {
        $path = DocxBuilder::withBody('<w:p/>');

        expect((new DocxReader)->read($path)->name)->toBe(basename($path))
            ->and((new DocxReader)->read($path, 'Contract A.docx')->name)->toBe('Contract A.docx');
    });

    it('reads a main document stored under another name', function () {
        $path = DocxBuilder::make([
            '_rels/.rels' => DocxBuilder::relationships(['rId1' => ['officeDocument', 'word/main.xml']]),
            'word/main.xml' => DocxBuilder::document('<w:p><w:r><w:t>Main</w:t></w:r></w:p>'),
        ]);
        $body = (new DocxReader)->read($path)->body();

        expect([$body->part, $body->text()])->toBe(['word/main.xml', 'Main']);
    });

    it('treats moved text like a tracked deletion and insertion', function () {
        $runs = readBody('<w:p><w:moveFrom w:id="1" w:author="A"><w:r><w:t>gone</w:t></w:r></w:moveFrom>'
            .'<w:moveTo w:id="2" w:author="A"><w:r><w:t>here</w:t></w:r></w:moveTo></w:p>')->body()->paragraphs[0]->runs;

        expect(array_map(fn ($r) => [$r->text, $r->inserted], $runs))->toBe([['here', true]]);
    });

    it('reads carriage returns and positional tabs', function () {
        expect(readBody('<w:p><w:r><w:t>A</w:t><w:cr/><w:t>B</w:t><w:ptab w:relativeTo="margin" w:alignment="right" w:leader="none"/><w:t>C</w:t></w:r></w:p>')->body()->paragraphs[0]->text)
            ->toBe("A\nB\tC");
    });

    it('labels a nested field result with the innermost field', function () {
        $paragraph = readBody('<w:p>'
            .'<w:r><w:fldChar w:fldCharType="begin"/><w:instrText> HYPERLINK \l "_Toc1" </w:instrText><w:fldChar w:fldCharType="separate"/></w:r>'
            .'<w:r><w:t xml:space="preserve">See page </w:t></w:r>'
            .'<w:r><w:fldChar w:fldCharType="begin"/><w:instrText> PAGEREF _Toc1 \h </w:instrText><w:fldChar w:fldCharType="separate"/><w:t>4</w:t><w:fldChar w:fldCharType="end"/></w:r>'
            .'<w:r><w:fldChar w:fldCharType="end"/></w:r></w:p>')->body()->paragraphs[0];

        expect($paragraph->text)->toBe('See page 4')
            ->and(array_map(fn ($r) => $r->field, $paragraph->runs))->toBe(['HYPERLINK \l "_Toc1"', 'PAGEREF _Toc1 \h']);
    });

    it('keeps following fields whose markers sit in hidden runs', function () {
        $paragraph = readBody('<w:p><w:r><w:rPr><w:vanish/></w:rPr><w:fldChar w:fldCharType="begin"/><w:instrText> PAGE </w:instrText><w:fldChar w:fldCharType="separate"/></w:r>'
            .'<w:r><w:t>7</w:t></w:r><w:r><w:rPr><w:vanish/></w:rPr><w:fldChar w:fldCharType="end"/></w:r><w:r><w:t xml:space="preserve"> after</w:t></w:r></w:p>')->body()->paragraphs[0];

        expect(array_map(fn ($r) => [$r->text, $r->field], $paragraph->runs))->toBe([['7', 'PAGE'], [' after', null]]);
    });

    it('carries an open field across paragraphs', function () {
        $paragraphs = readBody('<w:p><w:r><w:fldChar w:fldCharType="begin"/><w:instrText> TOC </w:instrText><w:fldChar w:fldCharType="separate"/><w:t>Entry one</w:t></w:r></w:p>'
            .'<w:p><w:r><w:t>Entry two</w:t><w:fldChar w:fldCharType="end"/></w:r></w:p><w:p><w:r><w:t>Body</w:t></w:r></w:p>')->body()->paragraphs;

        expect(array_map(fn ($p) => [$p->text, $p->runs[0]->field], $paragraphs))->toBe([['Entry one', 'TOC'], ['Entry two', 'TOC'], ['Body', null]]);
    });

    it('keeps the stored text of caps runs and flags the caps', function () {
        $run = readBody('<w:p><w:r><w:rPr><w:caps/></w:rPr><w:t>gulfstream</w:t></w:r></w:p>')->body()->paragraphs[0]->runs[0];

        expect([$run->text, $run->format->caps])->toBe(['gulfstream', true]);
    });

    it('defaults the list level to 0 when only the list id is set', function () {
        $paragraph = readBody('<w:p><w:pPr><w:numPr><w:numId w:val="2"/></w:numPr></w:pPr><w:r><w:t>Item</w:t></w:r></w:p>')->body()->paragraphs[0];

        expect([$paragraph->numberingId, $paragraph->numberingLevel])->toBe([2, 0]);
    });

    it('counts table rows wrapped in content controls', function () {
        $row = fn (string $text) => '<w:tr><w:tc><w:p><w:r><w:t>'.$text.'</w:t></w:r></w:p></w:tc></w:tr>';
        $paragraphs = readBody('<w:tbl>'.$row('first').'<w:sdt><w:sdtContent>'.$row('second').'</w:sdtContent></w:sdt>'.$row('third').'</w:tbl>')->body()->paragraphs;

        expect(array_map(fn ($p) => [$p->text, $p->cell->row], $paragraphs))->toBe([['first', 0], ['second', 1], ['third', 2]]);
    });

    it('reads one story for a header used by several sections, and locates its table cells', function () {
        $path = DocxBuilder::make([
            'word/document.xml' => DocxBuilder::document(
                '<w:p><w:pPr><w:sectPr><w:headerReference w:type="default" r:id="rId1"/></w:sectPr></w:pPr></w:p>'
                .'<w:sectPr><w:headerReference w:type="default" r:id="rId1"/></w:sectPr>'
            ),
            'word/_rels/document.xml.rels' => DocxBuilder::relationships(['rId1' => ['header', 'header1.xml']]),
            'word/header1.xml' => DocxBuilder::header('<w:tbl><w:tr><w:tc><w:p><w:r><w:t>Logo</w:t></w:r></w:p></w:tc>'
                .'<w:tc><w:p><w:r><w:t>No. 22</w:t></w:r></w:p></w:tc></w:tr></w:tbl>'),
        ]);
        $document = (new DocxReader)->read($path);

        expect($document->headers())->toHaveCount(1)
            ->and($document->sections[1]->headers[0]->inherited)->toBeFalse()
            ->and(array_map(fn ($p) => [$p->text, $p->cell->table, $p->cell->cell, $p->section], $document->headers()[0]->paragraphs))
            ->toBe([['Logo', 0, 0, null], ['No. 22', 0, 1, null]]);
    });

    it('reads a document with a footer and no header', function () {
        $path = DocxBuilder::make([
            'word/document.xml' => DocxBuilder::document('<w:p/><w:sectPr><w:footerReference w:type="default" r:id="rId2"/></w:sectPr>'),
            'word/_rels/document.xml.rels' => DocxBuilder::relationships(['rId2' => ['footer', 'footer1.xml']]),
            'word/footer1.xml' => DocxBuilder::header('<w:p><w:r><w:t>Only a footer</w:t></w:r></w:p>', 'ftr'),
        ]);
        $document = (new DocxReader)->read($path);

        expect($document->headers())->toBe([])
            ->and($document->footers()[0]->text())->toBe('Only a footer')
            ->and($document->sections[0]->headers)->toBe([]);
    });

    it('reads a document with no section properties', function () {
        $document = readBody('<w:p><w:r><w:t>Bare</w:t></w:r></w:p>');

        expect($document->sections)->toBe([])
            ->and($document->stories)->toHaveCount(1)
            ->and($document->body()->paragraphs[0]->section)->toBe(0);
    });

    it('rejects a header part that is not WordprocessingML', function () {
        $path = DocxBuilder::make([
            'word/document.xml' => DocxBuilder::document('<w:p/><w:sectPr><w:headerReference w:type="default" r:id="rId1"/></w:sectPr>'),
            'word/_rels/document.xml.rels' => DocxBuilder::relationships(['rId1' => ['header', 'header1.xml']]),
            'word/header1.xml' => '<hdr><p>not word</p></hdr>',
        ]);

        expect(fn () => (new DocxReader)->read($path, 'x.docx'))->toThrow(InvalidDocxException::class, 'is not a Word document');
    });

    it('rejects a reference whose relationship points at the wrong kind of part', function () {
        $path = DocxBuilder::make([
            'word/document.xml' => DocxBuilder::document('<w:p/><w:sectPr><w:headerReference w:type="default" r:id="rId1"/></w:sectPr>'),
            'word/_rels/document.xml.rels' => DocxBuilder::relationships(['rId1' => ['footer', 'footer1.xml']]),
            'word/footer1.xml' => DocxBuilder::header('<w:p/>', 'ftr'),
        ]);

        expect(fn () => (new DocxReader)->read($path, 'x.docx'))->toThrow(InvalidDocxException::class, 'is damaged (header rId1');
    });
});
