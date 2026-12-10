<?php

namespace App\Services\Templates;

use App\Services\Docx\Data\DocxDocument;

/**
 * How much two contracts share their wording, from 0 (nothing) to 1 (the same text): the overlap of
 * their three-word sequences (Jaccard). Contracts copied from each other share almost every sequence;
 * the values that change only break the few sequences around them. Body text only, case ignored.
 */
final class DocumentSimilarity
{
    /** @var \WeakMap<DocxDocument, array<string, true>> */
    private \WeakMap $cache;

    public function __construct()
    {
        $this->cache = new \WeakMap;
    }

    public function ratio(DocxDocument $a, DocxDocument $b): float
    {
        $first = $this->shingles($a);
        $second = $this->shingles($b);
        if ($first === [] && $second === []) {
            return 1.0;
        }
        $shared = count(array_intersect_key($first, $second));

        return $shared / (count($first) + count($second) - $shared);
    }

    /** @return array<string, true> */
    private function shingles(DocxDocument $document): array
    {
        if (isset($this->cache[$document])) {
            return $this->cache[$document];
        }
        preg_match_all('/[\p{L}\p{N}]+/u', mb_strtolower($document->body()->text()), $m);
        $words = $m[0];

        $shingles = [];
        for ($i = 0; $i + 2 < count($words); $i++) {
            $shingles[$words[$i].' '.$words[$i + 1].' '.$words[$i + 2]] = true;
        }

        return $this->cache[$document] = $shingles;
    }
}
