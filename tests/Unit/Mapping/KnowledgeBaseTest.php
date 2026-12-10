<?php

use App\Services\Mapping\Catalog;
use App\Services\Mapping\KnowledgeBase;

it('reads one condition per section, with its code and cues', function () {
    $knowledge = KnowledgeBase::fromMarkdown(<<<'MD'
        # Title, ignored
        Intro, ignored.

        ## A general rule
        Values are copied exactly.

        ## Start Date
        Code: project_estimated_start_date
        Cues: commence the work on {value} | start date {value}
        Date the work starts.
        MD);

    expect($knowledge->conditions)->toHaveCount(2)
        ->and($knowledge->conditions[0]->code)->toBeNull()
        ->and($knowledge->conditions[0]->text)->toBe('Values are copied exactly.')
        ->and($knowledge->conditions[1]->cues)->toBe(['commence the work on {value}', 'start date {value}'])
        ->and($knowledge->forCode('project_estimated_start_date')[0]->asText())->toBe("## Start Date\nCode: project_estimated_start_date\nDate the work starts.");
});

it('covers every catalog code in the shipped conditions, with valid cues', function () {
    $knowledge = KnowledgeBase::fromFile(resource_path('analysis/conditions.md'));
    $catalog = Catalog::fromFile(resource_path('analysis/catalog.json'));

    foreach ($catalog->codes() as $code) {
        expect($knowledge->forCode($code))->not->toBeEmpty("No condition for {$code}");
    }
    foreach ($knowledge->conditions as $condition) {
        expect($condition->code === null || $catalog->get($condition->code) !== null)->toBeTrue("Unknown code {$condition->code}");
        foreach ($condition->cues as $cue) {
            expect($cue)->toContain('{value}');
        }
    }
});

it('refuses a catalog or conditions file it cannot read', function () {
    expect(fn () => Catalog::fromFile('/nonexistent/catalog.json'))->toThrow(RuntimeException::class)
        ->and(fn () => KnowledgeBase::fromFile('/nonexistent/conditions.md'))->toThrow(RuntimeException::class);
});
