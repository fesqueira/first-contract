<?php

use App\Services\Docx\DocxPackage;
use App\Services\Docx\InvalidDocxException;
use Tests\Support\DocxBuilder;

function openPackage(string $path, int $maxFileBytes = 1_000_000, int $maxPartBytes = 1_000_000): DocxPackage
{
    return DocxPackage::open($path, 'contract.docx', $maxFileBytes, $maxPartBytes);
}

function rawFile(string $content): string
{
    $path = tempnam(sys_get_temp_dir(), 'pkg');
    file_put_contents($path, $content);

    return $path;
}

describe('opening', function () {
    it('opens a ZIP package', function () {
        $package = openPackage(DocxBuilder::withBody('<w:p/>'));

        expect($package->name)->toBe('contract.docx')
            ->and($package->has('word/document.xml'))->toBeTrue()
            ->and($package->has('word/missing.xml'))->toBeFalse();
        $package->close();
    });

    it('rejects what it cannot open', function (Closure $path, string $message) {
        expect(fn () => openPackage($path()))->toThrow(InvalidDocxException::class, $message);
    })->with([
        'missing file' => [fn () => '/nonexistent/file.docx', 'could not be opened'],
        'directory' => [fn () => sys_get_temp_dir(), 'could not be opened'],
        'not a ZIP' => [fn () => rawFile('hello'), 'is not a Word document'],
        'empty file' => [fn () => rawFile(''), 'is not a Word document'],
        'OLE file (encrypted or .doc)' => [fn () => rawFile("\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1rest"), 'password-protected or in the old .doc format'],
    ]);

    it('checks the file size before opening', function () {
        expect(fn () => openPackage(DocxBuilder::withBody(str_repeat('<w:p/>', 200)), maxFileBytes: 50))
            ->toThrow(InvalidDocxException::class, 'is larger than');
    });
});

describe('reading XML parts', function () {
    it('returns the parsed part', function () {
        $dom = openPackage(DocxBuilder::withBody('<w:p/>'))->xml('word/document.xml');

        expect($dom->documentElement->localName)->toBe('document');
    });

    it('rejects parts it should not parse', function (array $parts, string $part, string $message) {
        $package = openPackage(DocxBuilder::make($parts), maxPartBytes: 500);

        expect(fn () => $package->xml($part))->toThrow(InvalidDocxException::class, $message);
    })->with([
        'missing part' => [['word/document.xml' => '<x/>'], 'word/header9.xml', 'is damaged (word/header9.xml cannot be read)'],
        'malformed XML' => [['word/document.xml' => '<a><b></a>'], 'word/document.xml', 'is damaged (word/document.xml'],
        'empty part' => [['word/document.xml' => ''], 'word/document.xml', 'is damaged'],
        'DOCTYPE' => [['word/document.xml' => '<!DOCTYPE a [<!ENTITY e "x">]><a>&e;</a>'], 'word/document.xml', 'is damaged'],
        'lowercase doctype' => [['word/document.xml' => '<!doctype a><a/>'], 'word/document.xml', 'is damaged'],
        'part over the limit (ZIP bomb)' => [['word/document.xml' => '<a>'.str_repeat('x', 1000).'</a>'], 'word/document.xml', 'is larger than'],
    ]);

    it('leaves the libxml error mode as it found it', function () {
        $previous = libxml_use_internal_errors(false);
        $package = openPackage(DocxBuilder::make(['word/document.xml' => '<broken']));

        try {
            $package->xml('word/document.xml');
        } catch (InvalidDocxException) {
        }

        expect(libxml_use_internal_errors($previous))->toBeFalse()
            ->and(libxml_get_errors())->toBe([]);
    });
});

describe('relationships', function () {
    it('resolves targets relative to the source part', function () {
        $rels = '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="r1" Type="t/header" Target="header1.xml"/>'
            .'<Relationship Id="r2" Type="t/footer" Target="/word/footer1.xml"/>'
            .'<Relationship Id="r3" Type="t/customXml" Target="../customXml/item1.xml"/>'
            .'<Relationship Id="r4" Type="t/image" Target="./media/../media/a.png"/>'
            .'<Relationship Id="r5" Type="t/header" Target="../../../etc/passwd"/>'
            .'<Relationship Id="r6" Type="t/hyperlink" Target="https://example.com" TargetMode="External"/>'
            .'</Relationships>';
        $package = openPackage(DocxBuilder::make(['word/document.xml' => '<a/>', 'word/_rels/document.xml.rels' => $rels]));

        expect($package->relationships('word/document.xml'))->toBe([
            'r1' => ['type' => 't/header', 'part' => 'word/header1.xml'],
            'r2' => ['type' => 't/footer', 'part' => 'word/footer1.xml'],
            'r3' => ['type' => 't/customXml', 'part' => 'customXml/item1.xml'],
            'r4' => ['type' => 't/image', 'part' => 'word/media/a.png'],
            'r5' => ['type' => 't/header', 'part' => null],
            'r6' => ['type' => 't/hyperlink', 'part' => null],
        ]);
    });

    it('returns no relationships for a part without a .rels file', function () {
        expect(openPackage(DocxBuilder::withBody('<w:p/>'))->relationships('word/document.xml'))->toBe([]);
    });

    it('finds the main document part from the package relationships', function () {
        $path = DocxBuilder::make([
            '_rels/.rels' => DocxBuilder::relationships(['rId1' => ['officeDocument', 'word/main.xml']]),
            'word/main.xml' => '<a/>',
        ]);

        expect(openPackage($path)->mainDocumentPart())->toBe('word/main.xml');
    });

    it('falls back to word/document.xml without package relationships', function () {
        $path = DocxBuilder::make(['word/document.xml' => '<a/>'], withPackageRelationships: false);

        expect(openPackage($path)->mainDocumentPart())->toBe('word/document.xml');
    });
});
