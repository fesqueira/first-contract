<?php

use App\Services\Mapping\CatalogField;
use App\Services\Mapping\TypeChecker;

it('tells dates, amounts and addresses from other text', function (string $value, string $kind) {
    expect((new TypeChecker)->kindOf($value))->toBe($kind);
})->with([
    ['March 9, 2026', 'date'],
    ['Sept. 30 2026', 'date'],
    ['03/09/2026', 'date'],
    ['2026-03-09', 'date'],
    ['$956,200.00', 'currency'],
    ['$1,284,500.00', 'currency'],
    ['$638000', 'currency'],
    ['77 Commerce Way, Clearwater, FL 33760', 'address'],
    ['1450 Harbor Point Drive, Suite 300, Tampa, FL 33602', 'address'],
    ['Gulfstream Mechanical Services, Inc.', 'text'],
    ['ten percent (10%)', 'percent'],
    ['5%', 'percent'],
    ['12.5 percent', 'percent'],
    ['10% of the Work', 'text'],
    ['Nine Hundred and 00/100 Dollars', 'text'],
    ['NB-2026-031', 'text'],
]);

it('accepts values that fit the field type, in every document', function () {
    $types = new TypeChecker;
    $date = new CatalogField('project_estimated_start_date', 'Start Date', 'date', '');
    $name = new CatalogField('project_name', 'Project Name', 'text', '');
    $scope = new CatalogField('scope_description', 'Scope Description', 'long_text', '');

    expect($types->accepts($date, ['April 20, 2026', 'June 1, 2026']))->toBeTrue()
        ->and($types->accepts($date, ['April 20, 2026', 'soon']))->toBeFalse()
        ->and($types->accepts($name, ['Riverside']))->toBeTrue()
        ->and($types->accepts($name, ['$956,200.00']))->toBeFalse()
        ->and($types->accepts($scope, ['Heating and ventilation']))->toBeFalse()
        ->and($types->accepts(new CatalogField('scope_retainage_percent', 'Retainage', 'percent', ''), ['ten percent (10%)', 'five percent (5%)']))->toBeTrue()
        ->and($types->accepts($name, ['ten percent (10%)']))->toBeFalse();
});
