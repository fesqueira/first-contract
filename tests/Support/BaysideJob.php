<?php

namespace Tests\Support;

use App\Services\Job\FillPlanBuilder;
use App\Services\Templates\StoredTemplate;
use App\Services\Templates\TemplateRepository;
use RuntimeException;
use ZipArchive;

/**
 * The brief's job (Bayside Concrete on the Lakewood project), as Renee types it, and the contract file
 * the browser would produce for it: the reference contract with every planned edit written in, as
 * SuperDoc does on screen 4.
 */
final class BaysideJob
{
    public const TYPED = [
        'scope_contract_number' => 'NB-2026-047-SC-006', 'project_name' => 'Lakewood Elementary School Addition',
        'scope_name' => 'Concrete Work', 'contract_effective_date' => 'July 1, 2026', 'selling_company_name' => 'Bayside Concrete Co.',
        'selling_company_issuing_office_address' => '5100 Gandy Blvd, Tampa, FL 33611', 'project_number' => 'NB-2026-047',
        'project_location_address' => '8800 Lakewood Ranch Road, Sarasota, FL 34240', 'project_owner_name' => 'Coastal County School Board',
        'selling_company_license_number' => 'CGC1533310', 'scope_amount' => '$638,000', 'project_estimated_start_date' => 'July 13, 2026',
        'project_estimated_end_date' => 'November 20, 2026', 'scope_retainage_percent' => '10', 'selling_company_default_signer_name' => 'Luis Ferreira',
        'selling_company_default_signer_title' => 'Owner', 'scope_description' => 'Concrete foundations and slab on grade.',
    ];

    /**
     * @param  array<string, string>  $changes  values to change, by catalog code
     * @return array<string, string> by field id
     */
    public static function inputs(StoredTemplate $template, array $changes = []): array
    {
        $typed = [...self::TYPED, ...$changes];
        $inputs = [];
        foreach ($template->fields->primaries() as $field) {
            if (isset($typed[$field->mapped->code])) {
                $inputs[$field->id()] = $typed[$field->mapped->code];
            }
        }

        return $inputs;
    }

    /**
     * The filled contract, written into the reference contract's XML (each value is in whole runs).
     *
     * @param  array<int|string, int>  $wording
     * @return string path of the .docx, in the system temp folder
     */
    public static function file(StoredTemplate $template, array $inputs, array $wording = []): string
    {
        $plan = app(FillPlanBuilder::class)->build($template, $inputs, $wording);
        if ($plan['problems'] !== []) {
            throw new RuntimeException('The job cannot be filled: '.implode(' ', $plan['problems']));
        }
        $source = app(TemplateRepository::class)->sourcePath($template->id, $template->documents[$template->base]['file']);
        $path = tempnam(sys_get_temp_dir(), 'filled').'.docx';
        copy($source, $path);

        $byPart = [];
        $structural = [];
        foreach ($plan['edits'] as $edit) {
            if (in_array($edit['kind'], ['clause_add', 'clause_remove'], true)) {
                $structural[] = $edit;
            } elseif ($edit['text'] !== $edit['expected']) {
                $byPart[$edit['part']][] = $edit;
            }
        }
        if ($structural !== []) {
            $byPart['word/document.xml'] ??= [];
        }
        $zip = new ZipArchive;
        $zip->open($path);
        foreach ($byPart as $part => $edits) {
            $xml = self::writeValues((string) $zip->getFromName($part), $edits);
            if ($part === 'word/document.xml' && $structural !== []) {
                $xml = self::addAndRemove($xml, $structural);
            }
            $zip->addFromString($part, $xml);
        }
        $zip->close();

        return $path;
    }

    /**
     * Writes each value at its exact place (paragraph and offsets, as DocxReader counts them: a tab or a
     * break is one character), the way SuperDoc's replace does, never anywhere else.
     */
    private static function writeValues(string $xml, array $edits): string
    {
        $dom = new \DOMDocument;
        $dom->loadXML($xml);
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        $paragraphs = iterator_to_array($xpath->query('//w:p'));

        $byParagraph = [];
        foreach ($edits as $edit) {
            $byParagraph[$edit['paragraph']][] = $edit;
        }
        foreach ($byParagraph as $index => $paragraphEdits) {
            // The paragraph's characters: text nodes are editable, tabs and breaks count as one character.
            $segments = [];
            $offset = 0;
            foreach ($xpath->query('.//w:r/*', $paragraphs[$index]) as $child) {
                $length = match ($child->localName) {
                    't' => mb_strlen($child->textContent),
                    'tab', 'ptab', 'br', 'cr', 'noBreakHyphen' => 1,
                    default => 0,
                };
                if ($length > 0) {
                    $segments[] = ['node' => $child->localName === 't' ? $child : null, 'start' => $offset, 'end' => $offset + $length];
                    $offset += $length;
                }
            }
            usort($paragraphEdits, fn ($a, $b) => $b['start'] <=> $a['start']);
            foreach ($paragraphEdits as $edit) {
                $first = true;
                foreach ($segments as $segment) {
                    if ($segment['end'] <= $edit['start'] || $segment['start'] >= $edit['end'] || $segment['node'] === null) {
                        continue;
                    }
                    $text = $segment['node']->textContent;
                    $from = max(0, $edit['start'] - $segment['start']);
                    $to = min(mb_strlen($text), $edit['end'] - $segment['start']);
                    $segment['node']->textContent = mb_substr($text, 0, $from).($first ? $edit['text'] : '').mb_substr($text, $to);
                    $segment['node']->setAttribute('xml:space', 'preserve');
                    $first = false;
                }
                if ($first) {
                    throw new RuntimeException("“{$edit['expected']}” is not in paragraph {$index} of {$edit['part']}.");
                }
            }
        }

        return $dom->saveXML();
    }

    /** Clauses added after (or before) a paragraph, or removed, as SuperDoc does with insert and blocks.delete. */
    private static function addAndRemove(string $xml, array $edits): string
    {
        $dom = new \DOMDocument;
        $dom->loadXML($xml);
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        $paragraphs = iterator_to_array($xpath->query('//w:body//w:p'));
        // Every target is found first, by its index in the reference contract, then the changes are made.
        $targets = array_map(fn (array $edit) => [$edit, $paragraphs[$edit['paragraph']]], $edits);
        $after = [];
        foreach ($targets as [$edit, $paragraph]) {
            if ($edit['kind'] === 'clause_remove') {
                $paragraph->parentNode->removeChild($paragraph);

                continue;
            }
            $declarations = implode(' ', array_map(fn ($prefix, $uri) => "xmlns:{$prefix}=\"{$uri}\"", array_keys($edit['namespaces']), $edit['namespaces']));
            $fragment = new \DOMDocument;
            $fragment->loadXML("<root {$declarations}>{$edit['ooxml']}</root>");
            $copy = $dom->importNode($fragment->documentElement->firstChild, true);
            $key = spl_object_id($paragraph);
            if ($edit['placement'] === 'before') {
                $paragraph->parentNode->insertBefore($copy, $paragraph);
            } else {
                // Several clauses after the same paragraph keep their order.
                $previous = $after[$key] ?? $paragraph;
                $previous->parentNode->insertBefore($copy, $previous->nextSibling);
                $after[$key] = $copy;
            }
        }

        return $dom->saveXML();
    }

    /** Changes a part of a contract file in place, for tests that break one thing. */
    public static function tamper(string $path, string $part, callable $change): string
    {
        $zip = new ZipArchive;
        $zip->open($path);
        $zip->addFromString($part, $change($zip->getFromName($part)));
        $zip->close();

        return $path;
    }
}
