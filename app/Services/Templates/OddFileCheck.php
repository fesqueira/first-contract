<?php

namespace App\Services\Templates;

use App\Services\Docx\Data\DocxDocument;

/**
 * Guards a template against a file that does not belong: a file sharing less than 30% of its wording
 * with every other file is flagged, so the person can remove it. Nothing is removed automatically.
 * Measured on the samples: subcontracts share 60–70% with each other, under 3% with an employment
 * agreement or a purchase order.
 */
final class OddFileCheck
{
    public const THRESHOLD = 0.3;

    public function __construct(
        private readonly DocumentSimilarity $similarity = new DocumentSimilarity,
        private readonly float $threshold = self::THRESHOLD,
    ) {}

    /**
     * @param  list<DocxDocument>  $documents
     * @return list<OddFile>
     */
    public function check(array $documents): array
    {
        $odd = [];
        foreach ($documents as $i => $document) {
            $best = 0.0;
            foreach ($documents as $j => $other) {
                if ($i !== $j) {
                    $best = max($best, $this->similarity->ratio($document, $other));
                }
            }
            if (count($documents) > 1 && $best < $this->threshold) {
                $odd[] = new OddFile($i, $document->name, round($best, 2));
            }
        }

        return $odd;
    }
}
