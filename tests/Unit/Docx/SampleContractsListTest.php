<?php

use App\Services\Contracts\SampleContracts;

beforeEach(function () {
    $this->dir = sys_get_temp_dir().'/samples-'.uniqid();
    mkdir($this->dir);
    foreach (['b.docx', 'a.docx', 'notes.txt', 'c.DOCX', 'd.docx.bak'] as $file) {
        touch($this->dir.'/'.$file);
    }
});

it('lists .docx files sorted by name', function () {
    expect((new SampleContracts($this->dir))->names())->toBe(['a.docx', 'b.docx']);
});

it('returns the path of a listed file', function () {
    expect((new SampleContracts($this->dir))->path('b.docx'))->toBe($this->dir.'/b.docx');
});

it('refuses anything that is not a listed name', function (string $name) {
    expect((new SampleContracts($this->dir))->path($name))->toBeNull();
})->with(['notes.txt', 'missing.docx', '../a.docx', './a.docx', 'sub/a.docx', '', 'A.DOCX']);

it('lists nothing for a folder that does not exist', function () {
    expect((new SampleContracts('/nonexistent/folder'))->names())->toBe([]);
});
