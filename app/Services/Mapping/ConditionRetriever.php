<?php

namespace App\Services\Mapping;

/**
 * Finds the conditions most relevant to a piece of text (keyword retrieval, BM25), so the AI
 * reads only the rules that matter for its candidates. Works offline and gives the same
 * answer every time.
 */
final class ConditionRetriever
{
    private const K1 = 1.2;

    private const B = 0.75;

    /** @var list<array<string, int>> word counts per condition */
    private array $counts = [];

    /** @var array<string, float> */
    private array $idf = [];

    private float $averageLength = 0.0;

    public function __construct(private readonly KnowledgeBase $knowledge)
    {
        $documentFrequency = [];
        foreach ($knowledge->conditions as $condition) {
            $words = Words::of($condition->title.' '.implode(' ', $condition->cues).' '.$condition->text);
            $counts = array_count_values($words);
            $this->counts[] = $counts;
            $this->averageLength += count($words);
            foreach (array_keys($counts) as $word) {
                $documentFrequency[$word] = ($documentFrequency[$word] ?? 0) + 1;
            }
        }

        $n = count($this->counts);
        $this->averageLength = $n ? $this->averageLength / $n : 0.0;
        foreach ($documentFrequency as $word => $df) {
            $this->idf[$word] = log(($n - $df + 0.5) / ($df + 0.5) + 1);
        }
    }

    /** @return list<Condition> the best matches first, only those sharing at least one word with the query */
    public function retrieve(string $query, int $limit = 3): array
    {
        $words = array_unique(Words::of($query));
        $scores = [];
        foreach ($this->counts as $i => $counts) {
            $length = array_sum($counts);
            $score = 0.0;
            foreach ($words as $word) {
                $tf = $counts[$word] ?? 0;
                if ($tf > 0) {
                    $score += $this->idf[$word] * $tf * (self::K1 + 1) / ($tf + self::K1 * (1 - self::B + self::B * $length / $this->averageLength));
                }
            }
            if ($score > 0) {
                $scores[$i] = $score;
            }
        }
        arsort($scores);

        return array_map(fn (int $i) => $this->knowledge->conditions[$i], array_slice(array_keys($scores), 0, $limit));
    }
}
