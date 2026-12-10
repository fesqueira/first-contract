<?php

namespace App\Services\Docx\Fields;

/**
 * Finds a label that every document puts in front of a value inside the same
 * piece of text ("Project: …", "Subcontract No. …"), so the value starts after it.
 */
final class LabelTrimmer
{
    /** Words that end a label even without a colon. */
    private const LABEL_WORDS = ['no', 'no.', 'nº', 'n°', '#', 'number'];

    /**
     * @param  list<string>  $texts  one per document
     * @return list<int> where the value starts in each text (0 when there is no shared label)
     */
    public function valueStarts(array $texts): array
    {
        $tokens = array_map(WordTokenizer::tokens(...), $texts);
        $shortest = min(array_map('count', $tokens));

        $labelEnd = null;
        for ($k = 0; $k < $shortest; $k++) {
            $word = $tokens[0][$k]['text'];
            foreach ($tokens as $list) {
                if ($list[$k]['text'] !== $word) {
                    break 2;
                }
            }
            if ($this->endsLabel($word)) {
                $labelEnd = $k;
            }
        }

        return array_map(
            fn (array $list, string $text) => $labelEnd === null ? 0 : ($list[$labelEnd + 1]['start'] ?? mb_strlen($text)),
            $tokens,
            $texts,
        );
    }

    private function endsLabel(string $word): bool
    {
        return str_ends_with($word, ':') || in_array(mb_strtolower($word), self::LABEL_WORDS, true);
    }
}
