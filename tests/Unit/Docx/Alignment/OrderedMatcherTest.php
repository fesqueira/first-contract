<?php

use App\Services\Docx\Alignment\OrderedMatcher;

function matchSteps(array $scores, int $rows, int $items): array
{
    return (new OrderedMatcher)->match($scores, $rows, $items);
}

it('pairs sequences that match one to one', function () {
    expect(matchSteps([[1.0, null], [null, 1.0]], 2, 2))->toBe([[0, 0], [1, 1]]);
});

it('leaves an extra item unpaired in its place', function () {
    // rows: A, C — items: A, B, C
    expect(matchSteps([[1.0, null, null], [null, null, 1.0]], 2, 3))->toBe([[0, 0], [null, 1], [1, 2]]);
});

it('leaves an extra row unpaired in its place', function () {
    expect(matchSteps([[1.0, null], [null, null], [null, 1.0]], 3, 2))->toBe([[0, 0], [1, null], [2, 1]]);
});

it('chooses the pairs with the highest total score', function () {
    // Both rows could take the item; the second fits better.
    expect(matchSteps([[0.6], [0.9]], 2, 1))->toBe([[0, null], [1, 0]]);
});

it('never crosses pairs, keeping both sequences in order', function () {
    // Row 0 fits item 1 and row 1 fits item 0: only one of them can be kept.
    $steps = matchSteps([[null, 1.0], [1.0, null]], 2, 2);

    expect(array_filter($steps, fn ($s) => $s[0] !== null && $s[1] !== null))->toHaveCount(1)
        ->and($steps)->toBe([[0, null], [1, 0], [null, 1]]);
});

it('prefers more pairs when they add up to more', function () {
    expect(matchSteps([[0.6, null], [0.9, 0.6]], 2, 2))->toBe([[0, 0], [1, 1]]);
});

it('lists the row before the item when neither can be paired', function () {
    expect(matchSteps([[null]], 1, 1))->toBe([[0, null], [null, 0]]);
});

it('handles empty sequences', function () {
    expect(matchSteps([], 0, 2))->toBe([[null, 0], [null, 1]])
        ->and(matchSteps([], 2, 0))->toBe([[0, null], [1, null]])
        ->and(matchSteps([], 0, 0))->toBe([]);
});
