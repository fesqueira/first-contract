<?php

namespace App\Services\Docx\Alignment;

use App\Services\Docx\Data\DocxDocument;
use App\Services\Docx\Data\Paragraph;
use App\Services\Docx\Data\StoryType;
use InvalidArgumentException;

/**
 * Lines up the paragraphs of several contracts and classifies each row:
 * identical, values differ, wording differs, or only in some documents.
 *
 * Body: articles are matched by title, then paragraphs inside each article by
 * cell position or text similarity. Headers and footers are aligned on their
 * own, matched by section and variant. The first document sets the row order.
 */
final class ParagraphAligner
{
    private readonly ArticleGrouper $grouper;

    private readonly SequenceAligner $sequenceAligner;

    private readonly DifferenceClassifier $classifier;

    public function __construct(
        float $minimumSimilarity = 0.5,
        ?ArticleGrouper $grouper = null,
        ?DifferenceClassifier $classifier = null,
    ) {
        $this->grouper = $grouper ?? new ArticleGrouper;
        $this->sequenceAligner = new SequenceAligner(new PairScorer($minimumSimilarity));
        $this->classifier = $classifier ?? new DifferenceClassifier;
    }

    /**
     * @param  list<DocxDocument>  $documents
     */
    public function align(array $documents): Alignment
    {
        $documents = array_values($documents);
        if (count($documents) < 2) {
            throw new InvalidArgumentException('Alignment needs at least two documents.');
        }

        return new Alignment(
            documents: array_map(fn (DocxDocument $d) => $d->name, $documents),
            rows: [
                ...$this->alignHeadersOrFooters($documents, StoryType::Header),
                ...$this->alignBodies($documents),
                ...$this->alignHeadersOrFooters($documents, StoryType::Footer),
            ],
        );
    }

    /**
     * @param  list<DocxDocument>  $documents
     * @return list<AlignedRow>
     */
    private function alignBodies(array $documents): array
    {
        $groupsByDocument = array_map(fn (DocxDocument $d) => $this->grouper->group($this->nonEmpty($d->body()->paragraphs)), $documents);

        $keyLists = array_map(fn (array $groups) => array_map(fn (ParagraphGroup $g) => $g->key, $groups), $groupsByDocument);
        $keys = $this->mergeOrder($keyLists);
        // The signature block always closes the body.
        if (in_array(ParagraphGroup::SIGNATURES, $keys, true)) {
            $keys = [...array_values(array_diff($keys, [ParagraphGroup::SIGNATURES])), ParagraphGroup::SIGNATURES];
        }

        $rows = [];
        foreach ($keys as $key) {
            $title = null;
            $paragraphLists = [];
            foreach ($groupsByDocument as $d => $groups) {
                $paragraphLists[$d] = [];
                foreach ($groups as $group) {
                    if ($group->key === $key) {
                        $paragraphLists[$d] = $group->paragraphs;
                        $title = $group->title;
                    }
                }
            }
            array_push($rows, ...$this->alignParagraphs($paragraphLists, StoryType::Body, $title));
        }

        return $rows;
    }

    /**
     * @param  list<DocxDocument>  $documents
     * @return list<AlignedRow>
     */
    private function alignHeadersOrFooters(array $documents, StoryType $kind): array
    {
        // Each document: "variant section" => paragraphs, once per part.
        $storiesByDocument = [];
        foreach ($documents as $d => $document) {
            $storiesByDocument[$d] = [];
            $seenParts = [];
            foreach ($document->sections as $section) {
                foreach ($kind === StoryType::Header ? $section->headers : $section->footers as $reference) {
                    if (isset($seenParts[$reference->part])) {
                        continue;
                    }
                    $seenParts[$reference->part] = true;
                    $story = $document->story($reference->part);
                    $storiesByDocument[$d][$reference->variant.' '.$section->index] = $story ? $this->nonEmpty($story->paragraphs) : [];
                }
            }
        }

        $rows = [];
        foreach ($this->mergeOrder(array_map('array_keys', $storiesByDocument)) as $key) {
            $paragraphLists = array_map(fn (array $stories) => $stories[$key] ?? [], $storiesByDocument);
            array_push($rows, ...$this->alignParagraphs($paragraphLists, $kind, null));
        }

        return $rows;
    }

    /**
     * @param  list<list<Paragraph>>  $paragraphLists  one list per document
     * @return list<AlignedRow>
     */
    private function alignParagraphs(array $paragraphLists, StoryType $story, ?string $heading): array
    {
        $documentCount = count($paragraphLists);
        $rows = [];
        foreach ($paragraphLists as $d => $paragraphs) {
            $rows = $this->sequenceAligner->add($rows, $this->items($paragraphs), $d, $documentCount);
        }

        return array_map(function (array $slots) use ($story, $heading) {
            $paragraphs = array_map(fn (?AlignmentItem $item) => $item?->paragraph, $slots);

            return new AlignedRow(
                story: $story,
                heading: $heading,
                paragraphs: $paragraphs,
                status: $this->classifier->classify(array_map(fn (?Paragraph $p) => $p?->text, $paragraphs)),
                similarity: $this->lowestSimilarity($slots),
            );
        }, $rows);
    }

    /**
     * @param  list<Paragraph>  $paragraphs
     * @return list<AlignmentItem>
     */
    private function items(array $paragraphs): array
    {
        // Table positions are counted from the start of the group, so the same table matches across documents.
        $tableOrdinals = [];
        $cellCounts = [];

        return array_map(function (Paragraph $p) use (&$tableOrdinals, &$cellCounts) {
            $location = null;
            if ($p->cell !== null) {
                $tableOrdinals[$p->cell->table] ??= count($tableOrdinals);
                $cell = "t{$tableOrdinals[$p->cell->table]}:r{$p->cell->row}:c{$p->cell->cell}";
                $cellCounts[$cell] = ($cellCounts[$cell] ?? -1) + 1;
                $location = "{$cell}:p{$cellCounts[$cell]}";
            }

            return new AlignmentItem($p, ComparisonText::of($p->text), $location);
        }, $paragraphs);
    }

    /**
     * @param  list<?AlignmentItem>  $slots
     */
    private function lowestSimilarity(array $slots): float
    {
        $present = array_values(array_filter($slots));
        if (count($present) < 2) {
            return 0.0;
        }

        $lowest = 1.0;
        foreach ($present as $i => $a) {
            foreach (array_slice($present, $i + 1) as $b) {
                $lowest = min($lowest, $a->text === $b->text ? 1.0 : TextSimilarity::ratio($a->text, $b->text));
            }
        }

        return $lowest;
    }

    /**
     * One order for keys from several documents: the first document's order, with keys
     * the others add placed right after the key that precedes them there.
     *
     * @param  list<list<?string>>  $keyLists
     * @return list<?string>
     */
    private function mergeOrder(array $keyLists): array
    {
        $order = [];
        foreach ($keyLists as $keys) {
            $previous = null;
            $hasPrevious = false;
            foreach ($keys as $key) {
                if (! in_array($key, $order, true)) {
                    $position = $hasPrevious ? array_search($previous, $order, true) + 1 : 0;
                    array_splice($order, $position, 0, [$key]);
                }
                $previous = $key;
                $hasPrevious = true;
            }
        }

        return $order;
    }

    /**
     * @param  list<Paragraph>  $paragraphs
     * @return list<Paragraph>
     */
    private function nonEmpty(array $paragraphs): array
    {
        return array_values(array_filter($paragraphs, fn (Paragraph $p) => trim($p->text) !== ''));
    }
}
