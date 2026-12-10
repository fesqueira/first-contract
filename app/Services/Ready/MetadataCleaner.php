<?php

namespace App\Services\Ready;

use DateTimeImmutable;
use DOMDocument;
use DOMXPath;
use ZipArchive;

/**
 * T31: the file details travel with the contract. The reference contract's title ("Subcontract
 * NB-2026-047-SC-005") would show the old number in Word's file properties and in search, so every old
 * value in them is replaced by this job's value, the dates become today's, and the preview picture of
 * the old contract is removed.
 */
final class MetadataCleaner
{
    private const TEXT_PARTS = ['docProps/core.xml', 'docProps/app.xml', 'docProps/custom.xml'];

    /** @param  array<string, string>  $replacements  old value => this job's value */
    public function clean(string $path, array $replacements, DateTimeImmutable $now): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            return;
        }
        // Longest first, whole values only, and nothing shorter than four characters ("5" is not a value to hunt).
        $replacements = array_filter($replacements, fn ($new, $old) => mb_strlen((string) $old) >= 4, ARRAY_FILTER_USE_BOTH);
        uksort($replacements, fn ($a, $b) => mb_strlen((string) $b) <=> mb_strlen((string) $a));
        $patterns = array_map(fn ($old) => '/(?<![\p{L}\p{N}])'.preg_quote((string) $old, '/').'(?![\p{L}\p{N}])/u', array_keys($replacements));
        $values = array_map(fn (string $new) => str_replace(['\\', '$'], ['\\\\', '\\$'], $new), array_values($replacements));

        foreach (self::TEXT_PARTS as $part) {
            $xml = $zip->getFromName($part);
            if ($xml === false) {
                continue;
            }
            $dom = new DOMDocument;
            if (! @$dom->loadXML($xml, LIBXML_NONET)) {
                continue;
            }
            $xpath = new DOMXPath($dom);
            foreach ($xpath->query('//text()') as $node) {
                $node->nodeValue = preg_replace($patterns, $values, $node->nodeValue);
            }
            if ($part === 'docProps/core.xml') {
                $this->stamp($xpath, $now);
            }
            $zip->addFromString($part, $dom->saveXML());
        }
        $this->removeThumbnail($zip);
        $zip->close();
    }

    private function stamp(DOMXPath $xpath, DateTimeImmutable $now): void
    {
        $xpath->registerNamespace('dcterms', 'http://purl.org/dc/terms/');
        $xpath->registerNamespace('cp', 'http://schemas.openxmlformats.org/package/2006/metadata/core-properties');
        $when = $now->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
        foreach ($xpath->query('//dcterms:created | //dcterms:modified') as $node) {
            $node->nodeValue = $when;
        }
        foreach ($xpath->query('//cp:revision') as $node) {
            $node->nodeValue = '1';
        }
        foreach ($xpath->query('//cp:lastModifiedBy | //cp:lastPrinted') as $node) {
            $node->nodeValue = '';
        }
    }

    /** The preview picture shows the contract it was saved from: it goes, with its links. */
    private function removeThumbnail(ZipArchive $zip): void
    {
        $removed = [];
        for ($i = $zip->numFiles - 1; $i >= 0; $i--) {
            $name = $zip->getNameIndex($i);
            if (preg_match('#^docProps/thumbnail\.[a-z]+$#i', $name)) {
                $zip->deleteName($name);
                $removed[] = $name;
            }
        }
        if ($removed === []) {
            return;
        }
        foreach (['_rels/.rels', '[Content_Types].xml'] as $part) {
            $xml = $zip->getFromName($part);
            $dom = new DOMDocument;
            if ($xml === false || ! @$dom->loadXML($xml, LIBXML_NONET)) {
                continue;
            }
            foreach (iterator_to_array($dom->getElementsByTagName('*')) as $node) {
                $target = ltrim($node->getAttribute('Target') ?: $node->getAttribute('PartName'), '/');
                if (in_array($target, $removed, true)) {
                    $node->parentNode->removeChild($node);
                }
            }
            $zip->addFromString($part, $dom->saveXML());
        }
    }
}
