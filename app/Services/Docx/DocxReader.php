<?php

namespace App\Services\Docx;

use App\Services\Docx\Data\DocxDocument;
use App\Services\Docx\Data\HeaderFooterReference;
use App\Services\Docx\Data\Paragraph;
use App\Services\Docx\Data\Run;
use App\Services\Docx\Data\RunFormat;
use App\Services\Docx\Data\Section;
use App\Services\Docx\Data\Story;
use App\Services\Docx\Data\StoryType;
use App\Services\Docx\Data\TableCellLocation;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use SplObjectStorage;

/**
 * Reads the visible text of a .docx (body, headers and footers) as paragraphs
 * and runs, keeping where every run sits so later steps can find it again.
 *
 * Text is read the way Word displays it: tracked deletions, field codes and
 * hidden text are left out; field results (page numbers) and tracked
 * insertions are kept and flagged.
 */
final class DocxReader
{
    public const NS_W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    private const NS_W_STRICT = 'http://purl.oclc.org/ooxml/wordprocessingml/main';

    private const NS_R = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private const NS_MC = 'http://schemas.openxmlformats.org/markup-compatibility/2006';

    private const VARIANTS = ['default', 'first', 'even'];

    public function __construct(
        private readonly int $maxFileBytes = 20 * 1024 * 1024,
        private readonly int $maxPartBytes = 50 * 1024 * 1024,
    ) {}

    /**
     * @param  string|null  $name  name shown in messages and in the result; defaults to the file name
     *
     * @throws InvalidDocxException
     */
    public function read(string $path, ?string $name = null): DocxDocument
    {
        $name ??= basename($path);
        $package = DocxPackage::open($path, $name, $this->maxFileBytes, $this->maxPartBytes);

        try {
            return $this->readPackage($package);
        } finally {
            $package->close();
        }
    }

    private function readPackage(DocxPackage $package): DocxDocument
    {
        $mainPart = $package->mainDocumentPart();
        if (! $package->has($mainPart)) {
            throw InvalidDocxException::notWord($package->name);
        }

        $document = $package->xml($mainPart);
        $this->assertWordprocessingRoot($document, $package->name);
        $relationships = $package->relationships($mainPart);

        $differentEvenPages = $this->differentEvenPages($package, $relationships);
        $xpath = $this->xpath($document);
        $sections = $this->readSections($xpath, $relationships, $differentEvenPages, $package->name);

        $stories = [new Story(StoryType::Body, $mainPart, $this->readParagraphs($xpath, trackSections: true))];

        // One story per header/footer part, in the order the sections first reference them.
        $seen = [];
        foreach ($sections as $section) {
            foreach ([...$section->headers, ...$section->footers] as $ref) {
                if (isset($seen[$ref->part])) {
                    continue;
                }
                $seen[$ref->part] = true;
                $partDocument = $package->xml($ref->part);
                $this->assertWordprocessingRoot($partDocument, $package->name);
                $stories[] = new Story($ref->kind, $ref->part, $this->readParagraphs($this->xpath($partDocument)), $ref->relationshipId);
            }
        }

        return new DocxDocument($package->name, $stories, $sections, $differentEvenPages);
    }

    private function assertWordprocessingRoot(DOMDocument $document, string $name): void
    {
        $namespace = $document->documentElement?->namespaceURI;
        if ($namespace === self::NS_W_STRICT) {
            throw InvalidDocxException::strict($name);
        }
        if ($namespace !== self::NS_W) {
            throw InvalidDocxException::notWord($name);
        }
    }

    private function xpath(DOMDocument $document): DOMXPath
    {
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('w', self::NS_W);
        $xpath->registerNamespace('r', self::NS_R);
        $xpath->registerNamespace('mc', self::NS_MC);

        return $xpath;
    }

    /**
     * @param  array<string, array{type: string, part: ?string}>  $relationships
     */
    private function differentEvenPages(DocxPackage $package, array $relationships): bool
    {
        foreach ($relationships as $rel) {
            if (str_ends_with($rel['type'], '/settings') && $rel['part'] !== null && $package->has($rel['part'])) {
                $setting = $this->xpath($package->xml($rel['part']))->query('/w:settings/w:evenAndOddHeaders')->item(0);

                return $setting instanceof DOMElement && $this->isOn($setting);
            }
        }

        return false;
    }

    // ---------------------------------------------------------------- sections

    /**
     * @param  array<string, array{type: string, part: ?string}>  $relationships
     * @return list<Section>
     */
    private function readSections(DOMXPath $xpath, array $relationships, bool $differentEvenPages, string $name): array
    {
        $nodes = $xpath->query('/w:document/w:body//w:sectPr[not(ancestor::w:sectPrChange) and not(ancestor::w:pPrChange)]');
        $current = ['header' => [], 'footer' => []];
        $sections = [];

        foreach ($nodes as $index => $sectPr) {
            /** @var DOMElement $sectPr */
            $explicit = ['header' => [], 'footer' => []];
            foreach ($xpath->query('w:headerReference | w:footerReference', $sectPr) as $reference) {
                /** @var DOMElement $reference */
                $kind = $reference->localName === 'headerReference' ? 'header' : 'footer';
                $variant = $reference->getAttributeNS(self::NS_W, 'type') ?: 'default';
                $explicit[$kind][$variant] = $reference->getAttributeNS(self::NS_R, 'id');
            }

            $titlePage = $xpath->query('w:titlePg', $sectPr)->item(0);
            $differentFirstPage = $titlePage instanceof DOMElement && $this->isOn($titlePage);

            $refs = ['header' => [], 'footer' => []];
            foreach (['header', 'footer'] as $kind) {
                foreach (self::VARIANTS as $variant) {
                    $inherited = ! isset($explicit[$kind][$variant]);
                    $relationshipId = $explicit[$kind][$variant] ?? $current[$kind][$variant] ?? null;
                    if ($relationshipId === null) {
                        continue;
                    }
                    $current[$kind][$variant] = $relationshipId;

                    $rel = $relationships[$relationshipId] ?? null;
                    if ($rel === null || $rel['part'] === null || ! str_ends_with($rel['type'], '/'.$kind)) {
                        throw InvalidDocxException::damaged($name, "{$kind} {$relationshipId}");
                    }

                    $refs[$kind][] = new HeaderFooterReference(
                        kind: StoryType::from($kind),
                        variant: $variant,
                        relationshipId: $relationshipId,
                        part: $rel['part'],
                        inherited: $inherited,
                        active: match ($variant) {
                            'first' => $differentFirstPage,
                            'even' => $differentEvenPages,
                            default => true,
                        },
                    );
                }
            }

            $sections[] = new Section($index, $differentFirstPage, $refs['header'], $refs['footer']);
        }

        return $sections;
    }

    // -------------------------------------------------------------- paragraphs

    /**
     * @return list<Paragraph>
     */
    private function readParagraphs(DOMXPath $xpath, bool $trackSections = false): array
    {
        // mc:Fallback repeats the content of mc:Choice (text boxes); reading both would duplicate text.
        $tables = new SplObjectStorage;
        foreach ($xpath->query('//w:tbl[not(ancestor::mc:Fallback)]') as $i => $table) {
            $tables[$table] = $i;
        }

        $paragraphs = [];
        $fieldStack = [];
        $section = 0;

        foreach ($xpath->query('//w:p[not(ancestor::mc:Fallback)]') as $p) {
            /** @var DOMElement $p */
            $runs = [];
            $text = '';
            $offset = 0;

            foreach ($xpath->query('.//w:r[not(ancestor::mc:Fallback)]', $p) as $r) {
                /** @var DOMElement $r */
                if ($this->closestParagraph($r) !== $p || $this->hasAncestorBefore($r, $p, ['del', 'moveFrom'])) {
                    continue;
                }

                [$runText, $field] = $this->runText($xpath, $r, $fieldStack);
                if ($runText === '') {
                    continue;
                }

                $length = mb_strlen($runText);
                $runs[] = new Run(
                    index: count($runs),
                    text: $runText,
                    start: $offset,
                    end: $offset + $length,
                    format: $this->runFormat($xpath, $r),
                    nodePath: (string) $r->getNodePath(),
                    field: $field,
                    inserted: $this->hasAncestorBefore($r, $p, ['ins', 'moveTo']),
                );
                $text .= $runText;
                $offset += $length;
            }

            $numbering = $xpath->query('w:pPr/w:numPr', $p)->item(0);
            $paragraphs[] = new Paragraph(
                index: count($paragraphs),
                text: $text,
                runs: $runs,
                nodePath: (string) $p->getNodePath(),
                styleId: $this->attr($xpath, 'w:pPr/w:pStyle', $p),
                cell: $this->cellLocation($xpath, $p, $tables),
                section: $trackSections ? $section : null,
                numberingId: $numbering ? $this->intAttr($xpath, 'w:numId', $numbering) : null,
                numberingLevel: $numbering ? ($this->intAttr($xpath, 'w:ilvl', $numbering) ?? 0) : null,
                inTextbox: $xpath->query('ancestor::w:txbxContent', $p)->length > 0,
            );

            // A paragraph carrying a w:sectPr is the last paragraph of its section.
            if ($trackSections && $xpath->query('w:pPr/w:sectPr', $p)->length > 0) {
                $section++;
            }
        }

        return $paragraphs;
    }

    /**
     * Visible text of a run and, when it is a field result, the field instruction.
     *
     * Complex fields (w:fldChar begin / w:instrText / separate / result / end) can span
     * several runs and paragraphs, so their state lives in $fieldStack across calls.
     *
     * @param  list<array{instruction: string, showingResult: bool}>  $fieldStack
     * @return array{0: string, 1: ?string}
     */
    private function runText(DOMXPath $xpath, DOMElement $r, array &$fieldStack): array
    {
        $vanish = $xpath->query('w:rPr/w:vanish', $r)->item(0);
        $hidden = $vanish instanceof DOMElement && $this->isOn($vanish);
        $simpleField = $xpath->query('ancestor::w:fldSimple[1]', $r)->item(0);
        $field = $simpleField instanceof DOMElement ? trim($simpleField->getAttributeNS(self::NS_W, 'instr')) : null;
        $text = '';

        foreach ($r->childNodes as $child) {
            if (! $child instanceof DOMElement || $child->namespaceURI !== self::NS_W) {
                continue;
            }

            if ($child->localName === 'fldChar') {
                $type = $child->getAttributeNS(self::NS_W, 'fldCharType');
                if ($type === 'begin') {
                    $fieldStack[] = ['instruction' => '', 'showingResult' => false];
                } elseif ($type === 'separate' && $fieldStack !== []) {
                    $fieldStack[array_key_last($fieldStack)]['showingResult'] = true;
                } elseif ($type === 'end') {
                    array_pop($fieldStack);
                }

                continue;
            }
            if ($child->localName === 'instrText') {
                if ($fieldStack !== []) {
                    $fieldStack[array_key_last($fieldStack)]['instruction'] .= $child->textContent;
                }

                continue;
            }

            $piece = match ($child->localName) {
                't' => $child->textContent,
                'tab', 'ptab' => "\t",
                'br', 'cr' => "\n",
                'noBreakHyphen' => '-',
                'sym' => $this->symbol($child),
                default => '',
            };
            if ($piece === '' || $hidden || $this->insideFieldCode($fieldStack)) {
                continue;
            }

            if ($fieldStack !== [] && $field === null) {
                $field = trim($fieldStack[array_key_last($fieldStack)]['instruction']);
            }
            $text .= $piece;
        }

        return [$text, $text === '' ? null : ($field ?: null)];
    }

    /** True while any open field is still in its instruction part (not displayed). */
    private function insideFieldCode(array $fieldStack): bool
    {
        foreach ($fieldStack as $field) {
            if (! $field['showingResult']) {
                return true;
            }
        }

        return false;
    }

    private function symbol(DOMElement $sym): string
    {
        $code = hexdec($sym->getAttributeNS(self::NS_W, 'char') ?: '0');

        return $code > 0 ? mb_chr((int) $code, 'UTF-8') : '';
    }

    private function runFormat(DOMXPath $xpath, DOMElement $r): RunFormat
    {
        $rPr = $xpath->query('w:rPr', $r)->item(0);
        if (! $rPr instanceof DOMElement) {
            return new RunFormat;
        }

        $flag = function (string $name) use ($xpath, $rPr): bool {
            $element = $xpath->query("w:{$name}", $rPr)->item(0);

            return $element instanceof DOMElement && $this->isOn($element);
        };
        $size = $this->attr($xpath, 'w:sz', $rPr);
        $underline = $this->attr($xpath, 'w:u', $rPr, allowEmpty: true);
        $fonts = $xpath->query('w:rFonts', $rPr)->item(0);

        return new RunFormat(
            bold: $flag('b'),
            italic: $flag('i'),
            underline: $underline !== null && $underline !== 'none',
            strike: $flag('strike') || $flag('dstrike'),
            caps: $flag('caps'),
            smallCaps: $flag('smallCaps'),
            size: is_numeric($size) ? (float) $size / 2 : null,
            font: $fonts instanceof DOMElement ? $this->firstAttr($fonts, ['ascii', 'hAnsi', 'cs', 'eastAsia', 'asciiTheme']) : null,
            color: $this->attr($xpath, 'w:color', $rPr),
            highlight: $this->attr($xpath, 'w:highlight', $rPr),
            styleId: $this->attr($xpath, 'w:rStyle', $rPr),
        );
    }

    /**
     * @param  SplObjectStorage<DOMNode, int>  $tables
     */
    private function cellLocation(DOMXPath $xpath, DOMElement $p, SplObjectStorage $tables): ?TableCellLocation
    {
        $cell = $xpath->query('ancestor::w:tc[1]', $p)->item(0);
        if (! $cell instanceof DOMElement) {
            return null;
        }
        $row = $xpath->query('ancestor::w:tr[1]', $cell)->item(0);
        $table = $xpath->query('ancestor::w:tbl[1]', $cell)->item(0);
        if (! $row || ! $table || ! isset($tables[$table])) {
            return null;
        }

        // Rows and cells may be wrapped in content controls or custom XML.
        $rows = iterator_to_array($xpath->query('w:tr | w:sdt/w:sdtContent/w:tr | w:customXml/w:tr', $table), false);
        $cells = iterator_to_array($xpath->query('w:tc | w:sdt/w:sdtContent/w:tc | w:customXml/w:tc', $row), false);

        return new TableCellLocation(
            table: $tables[$table],
            row: (int) array_search($row, $rows, true),
            cell: (int) array_search($cell, $cells, true),
            depth: $xpath->query('ancestor::w:tbl', $cell)->length,
        );
    }

    // ----------------------------------------------------------------- helpers

    private function closestParagraph(DOMNode $node): ?DOMElement
    {
        for ($n = $node->parentNode; $n !== null; $n = $n->parentNode) {
            if ($n instanceof DOMElement && $n->localName === 'p' && $n->namespaceURI === self::NS_W) {
                return $n;
            }
        }

        return null;
    }

    /** Whether $node has an ancestor named one of $names (w: namespace) below $stop. */
    private function hasAncestorBefore(DOMNode $node, DOMNode $stop, array $names): bool
    {
        for ($n = $node->parentNode; $n !== null && $n !== $stop; $n = $n->parentNode) {
            if ($n instanceof DOMElement && $n->namespaceURI === self::NS_W && in_array($n->localName, $names, true)) {
                return true;
            }
        }

        return false;
    }

    /** OOXML on/off property: present means on, unless w:val says otherwise. */
    private function isOn(DOMElement $element): bool
    {
        $value = $element->getAttributeNS(self::NS_W, 'val');

        return ! in_array(strtolower($value), ['0', 'false', 'off'], true);
    }

    private function attr(DOMXPath $xpath, string $query, DOMNode $context, bool $allowEmpty = false): ?string
    {
        $element = $xpath->query($query, $context)->item(0);
        if (! $element instanceof DOMElement) {
            return null;
        }
        $value = $element->getAttributeNS(self::NS_W, 'val');

        return $value !== '' || $allowEmpty ? $value : null;
    }

    private function intAttr(DOMXPath $xpath, string $query, DOMNode $context): ?int
    {
        $value = $this->attr($xpath, $query, $context);

        return is_numeric($value) ? (int) $value : null;
    }

    private function firstAttr(DOMElement $element, array $names): ?string
    {
        foreach ($names as $name) {
            $value = $element->getAttributeNS(self::NS_W, $name);
            if ($value !== '') {
                return $value;
            }
        }

        return null;
    }
}
