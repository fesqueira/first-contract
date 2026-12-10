<?php

use App\Services\Mapping\ConditionRetriever;
use App\Services\Mapping\KnowledgeBase;

beforeEach(fn () => $this->retriever = new ConditionRetriever(KnowledgeBase::fromFile(resource_path('analysis/conditions.md'))));

it('retrieves the conditions that fit a value and its context', function (string $query, string $code) {
    $codes = array_map(fn ($c) => $c->code, $this->retriever->retrieve($query, 3));

    expect($codes)->toContain($code);
})->with([
    ['April 20, 2026 3.1 Subcontractor shall commence the Work on', 'project_estimated_start_date'],
    ['Riverside Health Partners, LLC owned by (“Owner”)', 'project_owner_name'],
    ['CMC1250937 Subcontractor License No.', 'selling_company_license_number'],
    ['Heating, ventilation and air conditioning systems as shown on drawings SCOPE OF WORK', 'scope_description'],
]);

it('returns the best match first and nothing for unrelated words', function () {
    expect($this->retriever->retrieve('Subcontract Number NB-2026-031-SC-022')[0]->code)->toBe('scope_contract_number')
        ->and($this->retriever->retrieve('zzzz qqqq'))->toBe([]);
});
