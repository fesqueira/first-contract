<?php

namespace App\Services\Docx;

use DOMDocument;
use DOMElement;
use DOMXPath;
use ZipArchive;

/**
 * One paragraph of a .docx as Word XML, with the namespaces it needs: how a clause that only some
 * contracts have is copied into a new contract with its own formatting (spacing, fonts, size). The
 * paragraph and revision ids are dropped, so the copy cannot clash with ids already in the document.
 */
final class ParagraphXml
{
    private const DROPPED = ['paraId', 'textId', 'rsidR', 'rsidRPr', 'rsidRDefault', 'rsidP', 'rsidDel', 'rsidTr'];

    /**
     * @param  string  $nodePath  the paragraph's path in the part, as DocxReader gives it
     * @return array{xml: string, namespaces: array<string, string>}|null
     */
    public function extract(string $path, string $part, string $nodePath): ?array
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return null;
        }
        $xml = $zip->getFromName($part);
        $zip->close();
        $dom = new DOMDocument;
        if ($xml === false || ! @$dom->loadXML($xml, LIBXML_NONET)) {
            return null;
        }

        $xpath = new DOMXPath($dom);
        $namespaces = [];
        foreach ($xpath->query('namespace::*', $dom->documentElement) as $namespace) {
            if ($namespace->prefix !== 'xml' && $namespace->prefix !== '') {
                $namespaces[$namespace->prefix] = $namespace->nodeValue;
            }
            $xpath->registerNamespace($namespace->prefix, $namespace->nodeValue);
        }
        $paragraph = $xpath->query($nodePath)->item(0);
        if (! $paragraph instanceof DOMElement || $paragraph->localName !== 'p') {
            return null;
        }

        $copy = $paragraph->cloneNode(true);
        foreach ([$copy, ...iterator_to_array($copy->getElementsByTagName('*'))] as $element) {
            foreach (iterator_to_array($element->attributes) as $attribute) {
                if (in_array($attribute->localName, self::DROPPED, true)) {
                    $element->removeAttributeNode($attribute);
                }
            }
        }

        // The namespaces travel separately: the paragraph is sent without declarations of its own.
        $xml = preg_replace('/\s+xmlns:[A-Za-z0-9]+="[^"]*"/', '', $dom->saveXML($copy));

        return ['xml' => $xml, 'namespaces' => $namespaces];
    }
}
