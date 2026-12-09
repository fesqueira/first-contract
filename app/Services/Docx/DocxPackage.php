<?php

namespace App\Services\Docx;

use DOMDocument;
use DOMElement;
use ZipArchive;

/**
 * Read-only access to the parts of a .docx (a ZIP of XML files).
 *
 * @internal used by DocxReader
 */
final class DocxPackage
{
    private const NS_PACKAGE_RELATIONSHIPS = 'http://schemas.openxmlformats.org/package/2006/relationships';

    private function __construct(
        private readonly ZipArchive $zip,
        public readonly string $name,
        private readonly int $maxPartBytes,
    ) {}

    public static function open(string $path, string $name, int $maxFileBytes, int $maxPartBytes): self
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw InvalidDocxException::unreadable($name);
        }
        if (filesize($path) > $maxFileBytes) {
            throw InvalidDocxException::tooLarge($name, $maxFileBytes);
        }

        // Encrypted .docx files and old .doc files are OLE compound files, not ZIPs.
        $signature = (string) file_get_contents($path, false, null, 0, 8);
        if ($signature === "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1") {
            throw InvalidDocxException::protectedOrLegacy($name);
        }

        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw InvalidDocxException::notWord($name);
        }

        return new self($zip, $name, $maxPartBytes);
    }

    public function close(): void
    {
        $this->zip->close();
    }

    public function has(string $part): bool
    {
        return $this->zip->statName($part) !== false;
    }

    public function xml(string $part): DOMDocument
    {
        $stat = $this->zip->statName($part);
        if ($stat === false) {
            throw InvalidDocxException::damaged($this->name, $part);
        }
        // Guards against ZIP bombs: the uncompressed size is checked before reading.
        if ($stat['size'] > $this->maxPartBytes) {
            throw InvalidDocxException::tooLarge($this->name, $this->maxPartBytes);
        }

        $content = $this->zip->getFromName($part);
        // OOXML never uses a DOCTYPE; refusing it rules out entity expansion attacks.
        if ($content === false || trim($content) === '' || stripos($content, '<!DOCTYPE') !== false) {
            throw InvalidDocxException::damaged($this->name, $part);
        }

        $previous = libxml_use_internal_errors(true);
        $dom = new DOMDocument;
        $loaded = $dom->loadXML($content, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (! $loaded || ! $dom->documentElement) {
            throw InvalidDocxException::damaged($this->name, $part);
        }

        return $dom;
    }

    /**
     * Internal relationships of a part, keyed by id.
     *
     * @return array<string, array{type: string, part: ?string}> part is null when the target is outside the package
     */
    public function relationships(string $part): array
    {
        $dir = dirname($part) === '.' ? '' : dirname($part);
        $relsPart = ltrim($dir.'/_rels/'.basename($part).'.rels', '/');
        if (! $this->has($relsPart)) {
            return [];
        }

        $relationships = [];
        foreach ($this->xml($relsPart)->getElementsByTagNameNS(self::NS_PACKAGE_RELATIONSHIPS, 'Relationship') as $rel) {
            /** @var DOMElement $rel */
            $external = $rel->getAttribute('TargetMode') === 'External';
            $relationships[$rel->getAttribute('Id')] = [
                'type' => $rel->getAttribute('Type'),
                'part' => $external ? null : self::resolve($dir, $rel->getAttribute('Target')),
            ];
        }

        return $relationships;
    }

    /** Path of the main document part, normally word/document.xml. */
    public function mainDocumentPart(): string
    {
        foreach ($this->relationships('') as $rel) {
            if (str_ends_with($rel['type'], '/officeDocument') && $rel['part'] !== null) {
                return $rel['part'];
            }
        }

        return 'word/document.xml';
    }

    /** Resolves a relationship target against its source folder; null if it leaves the package. */
    private static function resolve(string $dir, string $target): ?string
    {
        $path = str_starts_with($target, '/') ? $target : $dir.'/'.$target;
        $segments = [];
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }
            if ($segment === '..') {
                if ($segments === []) {
                    return null;
                }
                array_pop($segments);

                continue;
            }
            $segments[] = $segment;
        }

        return $segments === [] ? null : implode('/', $segments);
    }
}
