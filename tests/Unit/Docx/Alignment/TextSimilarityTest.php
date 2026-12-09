<?php

/*
 * T11 specification: how similar two paragraphs are, from 0 (nothing in common) to 1 (same words).
 *
 * Words are compared in order (longest common subsequence), ignoring case and punctuation:
 * ratio = 2 × words in common, in order / (words in A + words in B).
 */

use App\Services\Docx\Alignment\TextSimilarity;

beforeEach(fn () => class_exists(TextSimilarity::class) || $this->markTestSkipped('T11: paragraph alignment is not built yet.'));

it('scores identical text as 1', function () {
    expect(TextSimilarity::ratio('Time is of the essence.', 'Time is of the essence.'))->toBe(1.0);
});

it('scores text with no words in common as 0', function () {
    expect(TextSimilarity::ratio('Riverside Medical Office Building', 'Lakewood Elementary School Addition'))->toBe(0.0);
});

it('ignores case, punctuation and spacing', function () {
    expect(TextSimilarity::ratio('Final payment, including retainage.', "final  payment including\tretainage"))->toBe(1.0);
});

it('counts words in common, in order', function (string $a, string $b, float $expected) {
    expect(TextSimilarity::ratio($a, $b))->toEqualWithDelta($expected, 0.001);
})->with([
    'one word changed of four' => ['a b c d', 'a b x d', 0.75],      // 2×3 / 8
    'one word added' => ['a b c', 'a b c d', 0.857],                  // 2×3 / 7
    'same words, reversed order' => ['a b c', 'c b a', 0.333],        // 2×1 / 6
    'numbers count as words' => ['retainage of 10%', 'retainage of 5%', 0.667],
]);

it('is symmetric', function () {
    $a = 'Subcontractor shall provide certificates of insurance.';
    $b = 'Subcontractor shall deliver certificates of insurance to Contractor.';

    expect(TextSimilarity::ratio($a, $b))->toBe(TextSimilarity::ratio($b, $a));
});

it('handles empty text', function () {
    expect(TextSimilarity::ratio('', ''))->toBe(1.0)
        ->and(TextSimilarity::ratio('', 'text'))->toBe(0.0)
        ->and(TextSimilarity::ratio('...', ''))->toBe(1.0);
});

it('handles accented letters as letters', function () {
    expect(TextSimilarity::ratio('Cláusula única', 'cláusula ÚNICA'))->toBe(1.0);
});
