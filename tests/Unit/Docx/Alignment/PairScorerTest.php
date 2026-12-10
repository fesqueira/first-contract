<?php

use App\Services\Docx\Alignment\AlignmentItem;
use App\Services\Docx\Alignment\PairScorer;
use App\Services\Docx\Data\Paragraph;

function scoredItem(string $text, ?string $location = null): AlignmentItem
{
    return new AlignmentItem(new Paragraph(0, $text, [], '/w:document/w:body/w:p[1]'), $text, $location);
}

it('gives 1 to the same comparison text', function () {
    expect((new PairScorer)->score([scoredItem('Time is of the essence.')], scoredItem('Time is of the essence.')))->toBe(1.0);
});

it('gives 1 to the same table cell, whatever the text', function () {
    $row = [scoredItem('Riverside Medical Office Building', 't0:r0:c1:p0')];

    expect((new PairScorer)->score($row, scoredItem('Lakewood Elementary School Addition', 't0:r0:c1:p0')))->toBe(1.0)
        ->and((new PairScorer)->score($row, scoredItem('Lakewood Elementary School Addition', 't0:r1:c1:p0')))->toBeNull();
});

it('returns the similarity when it reaches the minimum, and null below it', function () {
    $row = [scoredItem('The Contractor shall pay within ten (10) days.')];

    expect((new PairScorer)->score($row, scoredItem('The Contractor shall pay within twenty (20) days.')))->toEqualWithDelta(0.75, 0.001)
        ->and((new PairScorer)->score($row, scoredItem('Notices shall be in writing.')))->toBeNull();
});

it('uses the best match among the paragraphs already in the row, skipping empty slots', function () {
    $row = [scoredItem('Notices shall be in writing.'), null, scoredItem('The Contractor shall pay within ten (10) days.')];

    expect((new PairScorer)->score($row, scoredItem('The Contractor shall pay within ten (10) days.')))->toBe(1.0);
});

it('never pairs with a row that has no paragraphs', function () {
    expect((new PairScorer(minimumSimilarity: 0.0))->score([null, null], scoredItem('Anything')))->toBeNull();
});

it('takes the minimum similarity from its constructor', function () {
    $row = [scoredItem('a b c d')];

    expect((new PairScorer(minimumSimilarity: 0.8))->score($row, scoredItem('a b x d')))->toBeNull()
        ->and((new PairScorer(minimumSimilarity: 0.7))->score($row, scoredItem('a b x d')))->toBe(0.75);
});
