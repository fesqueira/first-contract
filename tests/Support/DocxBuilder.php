<?php

namespace Tests\Support;

use ZipArchive;

/**
 * Builds small .docx files for tests, so edge cases do not need binary fixtures.
 */
final class DocxBuilder
{
    public const NAMESPACES = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" '
        .'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" '
        .'xmlns:mc="http://schemas.openxmlformats.org/markup-compatibility/2006" '
        .'xmlns:wps="http://schemas.microsoft.com/office/word/2010/wordprocessingShape" '
        .'xmlns:v="urn:schemas-microsoft-com:vml"';

    private const REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/';

    /** A document.xml whose body holds $bodyXml. */
    public static function document(string $bodyXml): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<w:document '.self::NAMESPACES.'><w:body>'.$bodyXml.'</w:body></w:document>';
    }

    public static function header(string $xml, string $root = 'hdr'): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?><w:'.$root.' '.self::NAMESPACES.'>'.$xml.'</w:'.$root.'>';
    }

    /**
     * @param  array<string, array{0: string, 1: string}>  $relationships  id => [type suffix, target], e.g. 'rId1' => ['header', 'header1.xml']
     */
    public static function relationships(array $relationships): string
    {
        $xml = '';
        foreach ($relationships as $id => [$type, $target]) {
            $xml .= '<Relationship Id="'.$id.'" Type="'.self::REL.$type.'" Target="'.$target.'"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$xml.'</Relationships>';
    }

    /**
     * Writes a .docx to a temp file and returns its path. The package-level
     * relationships are added unless $parts provides them or $withPackageRelationships is false.
     *
     * @param  array<string, string>  $parts  path inside the package => content
     */
    public static function make(array $parts, bool $withPackageRelationships = true): string
    {
        if ($withPackageRelationships) {
            $parts += [
                '_rels/.rels' => self::relationships(['rId1' => ['officeDocument', 'word/document.xml']]),
            ];
        }

        $base = tempnam(sys_get_temp_dir(), 'docx');
        unlink($base);
        $path = $base.'.docx';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($parts as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();

        return $path;
    }

    /** A .docx with only a body. */
    public static function withBody(string $bodyXml): string
    {
        return self::make(['word/document.xml' => self::document($bodyXml)]);
    }
}
