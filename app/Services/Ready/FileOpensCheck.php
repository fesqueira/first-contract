<?php

namespace App\Services\Ready;

use DOMDocument;
use ZipArchive;

/**
 * Item 7: the file opens in Word. Word cannot be run here, so the file is checked the way Word reads
 * it: a complete package, every part well-formed, every part with a declared type, and every internal
 * link pointing to a part that exists. Opening the produced contract in Word or LibreOffice stays part
 * of the delivery check (T34).
 */
final class FileOpensCheck
{
    public function check(string $path): CheckResult
    {
        $title = 'The file opens in Word';
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return new CheckResult('opens', $title, [], ['The file is not a Word document: it cannot be opened.']);
        }

        $problems = [];
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }
        foreach (['[Content_Types].xml', '_rels/.rels', 'word/document.xml'] as $required) {
            if (! in_array($required, $names, true)) {
                $problems[] = "A part Word needs is missing from the file ({$required}).";
            }
        }

        $types = $this->types((string) $zip->getFromName('[Content_Types].xml'));
        foreach ($names as $name) {
            if (str_ends_with($name, '/')) {
                continue;
            }
            $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if (! isset($types['overrides']['/'.$name]) && ! isset($types['defaults'][$extension])) {
                $problems[] = "Word would not know how to open one part of the file ({$name}).";
            }
            if (in_array($extension, ['xml', 'rels'], true)) {
                $dom = new DOMDocument;
                if (! @$dom->loadXML((string) $zip->getFromName($name), LIBXML_NONET)) {
                    $problems[] = "One part of the file is damaged ({$name}).";

                    continue;
                }
                if ($extension === 'rels') {
                    $problems = [...$problems, ...$this->brokenLinks($dom, $name, $names)];
                }
            }
        }
        $zip->close();

        $passed = $problems === [] ? ['All '.count($names).' parts of the Word file are present and readable, and every link inside it points to a part that exists.'] : [];

        return new CheckResult('opens', $title, $passed, $problems);
    }

    /** @return array{defaults: array<string, true>, overrides: array<string, true>} */
    private function types(string $xml): array
    {
        $types = ['defaults' => [], 'overrides' => []];
        $dom = new DOMDocument;
        if ($xml === '' || ! @$dom->loadXML($xml, LIBXML_NONET)) {
            return $types;
        }
        foreach ($dom->getElementsByTagName('Default') as $node) {
            $types['defaults'][strtolower($node->getAttribute('Extension'))] = true;
        }
        foreach ($dom->getElementsByTagName('Override') as $node) {
            $types['overrides'][$node->getAttribute('PartName')] = true;
        }

        return $types;
    }

    /** @return list<string> */
    private function brokenLinks(DOMDocument $rels, string $name, array $names): array
    {
        // word/_rels/document.xml.rels describes word/document.xml: targets are relative to word/.
        $folder = dirname(dirname($name));
        $folder = $folder === '.' ? '' : $folder.'/';
        $problems = [];
        foreach ($rels->getElementsByTagName('Relationship') as $link) {
            if ($link->getAttribute('TargetMode') === 'External') {
                continue;
            }
            $target = $link->getAttribute('Target');
            $resolved = str_starts_with($target, '/') ? ltrim($target, '/') : $this->normalise($folder.$target);
            if (! in_array($resolved, $names, true)) {
                $problems[] = "The file refers to a part that is not in it ({$resolved}).";
            }
        }

        return $problems;
    }

    private function normalise(string $path): string
    {
        $parts = [];
        foreach (explode('/', $path) as $segment) {
            if ($segment === '..') {
                array_pop($parts);
            } elseif ($segment !== '' && $segment !== '.') {
                $parts[] = $segment;
            }
        }

        return implode('/', $parts);
    }
}
