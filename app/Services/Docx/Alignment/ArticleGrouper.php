<?php

namespace App\Services\Docx\Alignment;

use App\Services\Docx\Data\Paragraph;

/**
 * Splits a body into groups: the text before the first article, one group per
 * article, and the signature block. Everything from "IN WITNESS WHEREOF" to
 * the end of the body is the signature group.
 */
final class ArticleGrouper
{
    /**
     * @param  list<Paragraph>  $paragraphs
     * @return list<ParagraphGroup>
     */
    public function group(array $paragraphs): array
    {
        $groups = [];
        $key = $title = null;
        $current = [];
        $seen = [];
        $inSignatures = false;

        foreach ($paragraphs as $paragraph) {
            $newTitle = null;
            if (! $inSignatures && HeadingDetector::startsSignatureBlock($paragraph)) {
                $newTitle = ParagraphGroup::SIGNATURES;
                $inSignatures = true;
            } elseif (! $inSignatures) {
                $newTitle = HeadingDetector::title($paragraph);
            }

            if ($newTitle !== null) {
                if ($current !== []) {
                    $groups[] = new ParagraphGroup($key, $title, $current);
                }
                $seen[$newTitle] = ($seen[$newTitle] ?? 0) + 1;
                $key = $seen[$newTitle] === 1 ? $newTitle : $newTitle.'#'.$seen[$newTitle];
                $title = $newTitle;
                $current = [];
            }
            $current[] = $paragraph;
        }

        if ($current !== []) {
            $groups[] = new ParagraphGroup($key, $title, $current);
        }

        return $groups;
    }
}
