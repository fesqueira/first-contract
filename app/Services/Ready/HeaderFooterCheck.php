<?php

namespace App\Services\Ready;

use App\Services\Docx\Data\StoryType;
use App\Services\Formats\Fill;
use App\Services\Templates\StoredTemplate;

/**
 * Item 6 (D10, T35, T31): a contract copied from an old one often keeps the old header. Every header and
 * footer the file defines is read: each value in it must be the same value the body has (the subcontract
 * number in the header and in the body table, the company in the footer and in the opening paragraph),
 * the page-number fields must still be there, and neither they nor the file details may carry a value
 * of an earlier contract.
 */
final class HeaderFooterCheck
{
    private const PAGE_FIELDS = ['PAGE' => 'page number', 'NUMPAGES' => 'page count'];

    /**
     * @param  list<Fill>  $fills
     * @param  list<array{value: string, document: string, where: string}>  $leftovers  found outside the body
     */
    public function check(StoredTemplate $template, array $fills, FilledContract $contract, FilledContract $reference, array $leftovers): CheckResult
    {
        $passed = [];
        $problems = [];
        $body = $contract->document->body()->text();
        $stories = [...$contract->document->headers(), ...$contract->document->footers()];
        $expected = count($reference->document->headers()) + count($reference->document->footers());

        if (count($stories) < $expected) {
            $problems[] = "The approved contract has {$expected} headers and footers; this file has ".count($stories).'.';
        }

        foreach ($stories as $story) {
            $where = $story->type === StoryType::Header ? 'header' : 'footer';
            $text = $story->text();
            foreach ($fills as $fill) {
                if ($fill->occurrence->locations[$template->base]?->part !== $story->part) {
                    continue;
                }
                $field = $template->fields->field($fill->field);
                $primary = $field?->variantOf ? $template->fields->field($field->variantOf) : $field;
                $label = mb_strtolower($primary?->mapped->label ?? $fill->field);
                if (! str_contains($text, $fill->text)) {
                    $problems[] = "The {$where} does not show this contract's {$label} ({$fill->text}).";

                    continue;
                }
                $inBody = $this->inBody($template, $fills, $primary?->id() ?? $fill->field, $body);
                if ($inBody === false) {
                    $problems[] = "The {$where} shows {$fill->text} as the {$label}, but the body does not.";
                } else {
                    $passed[] = ucfirst($where).": {$label} {$fill->text}".($inBody ? ', the same as in the body.' : '.');
                }
            }

            $before = $reference->instructions[$story->part] ?? [];
            foreach (self::PAGE_FIELDS as $code => $name) {
                if (! in_array($code, $before, true)) {
                    continue;
                }
                if (in_array($code, $contract->instructions[$story->part] ?? [], true)) {
                    $passed[] = ucfirst($where).": the {$name} is still filled in by Word.";
                } else {
                    $problems[] = "The {$name} is missing from the {$where}.";
                }
            }
        }

        foreach ($leftovers as $leftover) {
            $problems[] = "“{$leftover['value']}” from {$leftover['document']} is still in the {$leftover['where']}.";
        }
        if ($leftovers === []) {
            $passed[] = 'No header, footer or file detail carries a value of an earlier contract.';
        }
        if ($contract->title !== null && $contract->title !== '') {
            $passed[] = "File details: the title is “{$contract->title}”.";
        }

        return new CheckResult('header_footer', 'Header, footer and file details carry no old values', $problems === [] ? $passed : [], $problems);
    }

    /** Whether the body shows the same field's value: null when the field is not in the body. */
    private function inBody(StoredTemplate $template, array $fills, string $primary, string $body): ?bool
    {
        $any = null;
        foreach ($fills as $fill) {
            $field = $template->fields->field($fill->field);
            $id = $field?->variantOf ?? $fill->field;
            if ($id !== $primary || $fill->occurrence->locations[$template->base]?->part !== 'word/document.xml') {
                continue;
            }
            if (str_contains($body, $fill->text)) {
                return true;
            }
            $any = false;
        }

        return $any;
    }
}
