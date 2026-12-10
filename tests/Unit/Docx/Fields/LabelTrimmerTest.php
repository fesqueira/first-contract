<?php

use App\Services\Docx\Fields\LabelTrimmer;

it('starts the value after a label every document shares', function (array $texts, array $starts) {
    expect((new LabelTrimmer)->valueStarts($texts))->toBe($starts);
})->with([
    'colon' => [['Project: Riverside', 'Project: Lakewood'], [9, 9]],
    'number sign' => [['Subcontract No. NB-022', 'Subcontract No. NB-005'], [16, 16]],
    'last label wins' => [['Re: Contract No. 7', 'Re: Contract No. 9'], [17, 17]],
]);

it('keeps the whole text when there is no shared label', function (array $texts) {
    expect((new LabelTrimmer)->valueStarts($texts))->toBe([0, 0]);
})->with([
    'no label' => [['Riverside Health', 'Coastal Board']],
    'label not shared' => [['Owner: Riverside', 'Client: Coastal']],
    'label is the value' => [['Title: CEO', 'Name: CEO']],
]);
