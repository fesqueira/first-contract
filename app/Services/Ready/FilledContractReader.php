<?php

namespace App\Services\Ready;

use App\Services\Docx\DocxReader;
use App\Services\Docx\InvalidDocxException;
use DOMDocument;
use DOMXPath;
use ZipArchive;

/** Reads a contract file back for the checks: paragraphs, metadata text and page-number fields. */
final class FilledContractReader
{
    private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    public function __construct(private readonly DocxReader $reader) {}

    /** @throws InvalidDocxException */
    public function read(string $path): FilledContract
    {
        $document = $this->reader->read($path, 'contract.docx');

        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new InvalidDocxException('The contract file cannot be opened.');
        }
        $metadata = [];
        foreach (['docProps/core.xml', 'docProps/app.xml', 'docProps/custom.xml'] as $part) {
            $xml = $zip->getFromName($part);
            if ($xml !== false) {
                $metadata[$part] = $this->text($xml);
            }
        }
        $title = $this->title((string) $zip->getFromName('docProps/core.xml'));
        $instructions = [];
        foreach ([...$document->headers(), ...$document->footers()] as $story) {
            $instructions[$story->part] = $this->instructions((string) $zip->getFromName($story->part));
        }
        $zip->close();

        return new FilledContract($path, $document, $metadata, $instructions, $title);
    }

    private function title(string $xml): ?string
    {
        $dom = new DOMDocument;
        if ($xml === '' || ! @$dom->loadXML($xml, LIBXML_NONET)) {
            return null;
        }
        $node = $dom->getElementsByTagNameNS('http://purl.org/dc/elements/1.1/', 'title')->item(0);

        return $node ? trim($node->textContent) : null;
    }

    private function text(string $xml): string
    {
        $dom = new DOMDocument;

        if (! @$dom->loadXML($xml, LIBXML_NONET)) {
            return '';
        }
        $pieces = [];
        foreach ((new DOMXPath($dom))->query('//text()') as $node) {
            if (trim($node->nodeValue) !== '') {
                $pieces[] = trim($node->nodeValue);
            }
        }

        return implode(' · ', $pieces);
    }

    /** @return list<string> the field codes, such as PAGE and NUMPAGES */
    private function instructions(string $xml): array
    {
        $dom = new DOMDocument;
        if ($xml === '' || ! @$dom->loadXML($xml, LIBXML_NONET)) {
            return [];
        }
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('w', self::W);
        $codes = [];
        foreach ($xpath->query('//w:instrText') as $node) {
            $codes[] = $node->textContent;
        }
        foreach ($xpath->query('//w:fldSimple/@w:instr') as $node) {
            $codes[] = $node->nodeValue;
        }
        $names = [];
        foreach ($codes as $code) {
            if (preg_match('/^\s*([A-Z]+)/', $code, $m)) {
                $names[] = $m[1];
            }
        }

        return $names;
    }
}
