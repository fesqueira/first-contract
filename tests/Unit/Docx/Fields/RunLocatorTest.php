<?php

use App\Services\Docx\Fields\RunLocator;
use Tests\Support\ContractFixture;

beforeEach(function () {
    // "Name: " 0-6 | "Thomas J. Oyelaran" 6-24 | ", " 24-26 | "Gulfstream" 26-36
    $this->paragraph = ContractFixture::read([['runs' => ['Name: ', 'Thomas J. Oyelaran', ', ', 'Gulfstream']]])->body()->paragraphs[0];
});

it('names the run that is exactly the value', function () {
    expect((new RunLocator)->locate($this->paragraph, 6, 24))->toBe(['runs' => [1], 'wholeRuns' => true]);
});

it('names every run a value spans', function () {
    expect((new RunLocator)->locate($this->paragraph, 6, 36))->toBe(['runs' => [1, 2, 3], 'wholeRuns' => true]);
});

it('says when the value is only part of a run', function () {
    expect((new RunLocator)->locate($this->paragraph, 26, 30))->toBe(['runs' => [3], 'wholeRuns' => false]);
});

it('names no run for an empty span', function () {
    expect((new RunLocator)->locate($this->paragraph, 6, 6))->toBe(['runs' => [], 'wholeRuns' => false]);
});
