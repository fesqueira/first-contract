<?php

namespace Tests\Support;

use App\Services\Docx\Data\DocxDocument;
use App\Services\Docx\DocxReader;

/**
 * Builds a contract from a readable list of blocks and reads it back, so
 * alignment tests can describe documents in a few lines.
 *
 * A block is one of:
 *  - 'Some text'                                  a paragraph with one run ('' is an empty paragraph)
 *  - ['runs' => ['a', 'b'], 'bold' => [1]]        a paragraph split into runs, some of them bold
 *  - ['style' => 'Heading1', 'text' => 'Payment'] a paragraph with a paragraph style
 *  - ['table' => [['Project', 'Riverside'], ...]] a table, one inner array per row, one string per cell
 */
final class ContractFixture
{
    /**
     * @param  list<string|array<string, mixed>>  $blocks
     * @param  list<string>  $header  paragraphs of the default header
     * @param  list<string>  $footer  paragraphs of the default footer
     * @param  list<string>|null  $firstPageHeader  paragraphs of a first-page header (turns on "different first page")
     */
    public static function read(array $blocks, string $name = 'contract.docx', array $header = [], array $footer = [], ?array $firstPageHeader = null): DocxDocument
    {
        $parts = [];
        $relationships = [];
        $references = '';

        foreach (['header' => $header, 'footer' => $footer, 'first' => $firstPageHeader] as $kind => $paragraphs) {
            if (! $paragraphs) {
                continue;
            }
            $isFooter = $kind === 'footer';
            $id = 'rId'.ucfirst($kind);
            $part = ($isFooter ? 'footer' : 'header').($kind === 'first' ? '2' : '1').'.xml';
            $parts['word/'.$part] = DocxBuilder::header(implode('', array_map(self::paragraph(...), $paragraphs)), $isFooter ? 'ftr' : 'hdr');
            $relationships[$id] = [$isFooter ? 'footer' : 'header', $part];
            $references .= '<w:'.($isFooter ? 'footer' : 'header').'Reference w:type="'.($kind === 'first' ? 'first' : 'default').'" r:id="'.$id.'"/>';
        }
        if ($firstPageHeader !== null) {
            $references .= '<w:titlePg/>';
        }

        $body = implode('', array_map(self::block(...), $blocks)).'<w:sectPr>'.$references.'</w:sectPr>';
        $parts['word/document.xml'] = DocxBuilder::document($body);
        if ($relationships) {
            $parts['word/_rels/document.xml.rels'] = DocxBuilder::relationships($relationships);
        }

        return (new DocxReader)->read(DocxBuilder::make($parts), $name);
    }

    private static function block(string|array $block): string
    {
        if (is_array($block) && isset($block['table'])) {
            $rows = array_map(
                fn (array $cells) => '<w:tr>'.implode('', array_map(fn (string $cell) => '<w:tc>'.self::paragraph($cell).'</w:tc>', $cells)).'</w:tr>',
                $block['table'],
            );

            return '<w:tbl>'.implode('', $rows).'</w:tbl>';
        }

        return self::paragraph($block);
    }

    private static function paragraph(string|array $block): string
    {
        $runs = is_string($block) ? [$block] : ($block['runs'] ?? [$block['text']]);
        $bold = is_array($block) ? ($block['bold'] ?? []) : [];
        $style = is_array($block) && isset($block['style']) ? '<w:pPr><w:pStyle w:val="'.$block['style'].'"/></w:pPr>' : '';

        $xml = '';
        foreach ($runs as $i => $text) {
            if ($text === '') {
                continue;
            }
            $properties = in_array($i, $bold, true) ? '<w:rPr><w:b/></w:rPr>' : '';
            $xml .= '<w:r>'.$properties.'<w:t xml:space="preserve">'.htmlspecialchars($text, ENT_XML1).'</w:t></w:r>';
        }

        return '<w:p>'.$style.$xml.'</w:p>';
    }
}
