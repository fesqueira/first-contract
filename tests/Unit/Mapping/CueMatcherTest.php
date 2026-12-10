<?php

use App\Services\Mapping\CueMatcher;
use App\Services\Mapping\ValueContext;

function cueScore(string $cue, string $before, string $after = ''): int
{
    return (new CueMatcher)->score($cue, new ValueContext($before, 'VALUE', $after));
}

it('matches words right before the value and counts them', function () {
    expect(cueScore('commence the work on {value}', '3.1 Subcontractor shall commence the Work on'))->toBe(4);
});

it('matches words right after the value', function () {
    expect(cueScore('{value} the contract sum', '(', ') (the “Contract Sum”), subject to'))->toBe(3);
});

it('ignores case and punctuation', function () {
    expect(cueScore('subcontract no {value}', "NORTHGATE\t\tSubcontract No."))->toBe(2);
});

it('needs the nearest words to touch the value', function () {
    expect(cueScore('commence the work on {value}', 'shall commence the Work on or before'))->toBe(0)
        ->and(cueScore('{value} the contract sum', '', 'and the Contract Sum'))->toBe(0);
});

it('lets parts split by … sit further away, in order', function () {
    expect(cueScore('substantial completion … no later than {value}', 'achieve Substantial Completion of the Work no later than'))->toBe(5)
        ->and(cueScore('subcontractor … name {value}', 'SIGNATURES SUBCONTRACTOR: Name:'))->toBe(2)
        ->and(cueScore('subcontractor … name {value}', 'Name: SUBCONTRACTOR'))->toBe(0);
});

it('lets a … next to the value leave a gap there too', function () {
    expect(cueScore('scope of work … {value}', 'SCOPE OF WORK 1.1 Subcontractor shall furnish the following work:'))->toBe(3);
});

it('compares whole words', function () {
    expect(cueScore('contractor … name {value}', 'SUBCONTRACTOR: Name:'))->toBe(0);
});

it('does not match a cue without {value} or without words', function () {
    expect(cueScore('project name', 'project name'))->toBe(0)
        ->and(cueScore('{value}', 'anything'))->toBe(0);
});
