<?php

use App\Http\Controllers\Revision\AddReviewer;
use App\Http\Controllers\Revision\ListReviewers;
use App\Http\Controllers\Revision\RemoveReviewer;
use App\Http\Controllers\Revision\SendForRevision;
use App\Http\Controllers\Templates\AddToTemplate;
use App\Http\Controllers\Templates\CheckJobValues;
use App\Http\Controllers\Templates\CheckReadiness;
use App\Http\Controllers\Templates\ConfirmContract;
use App\Http\Controllers\Templates\CreateTemplate;
use App\Http\Controllers\Templates\DeleteTemplate;
use App\Http\Controllers\Templates\DownloadContract;
use App\Http\Controllers\Templates\DownloadTemplateSource;
use App\Http\Controllers\Templates\ExtractJob;
use App\Http\Controllers\Templates\ListTemplates;
use App\Http\Controllers\Templates\PlanFill;
use App\Http\Controllers\Templates\RemoveFromTemplate;
use App\Http\Controllers\Templates\RenameTemplate;
use App\Http\Controllers\Templates\SaveStandard;
use App\Http\Controllers\Templates\ShowJobForm;
use App\Http\Controllers\Templates\ShowTemplate;
use App\Services\Contracts\SampleContracts;
use App\Services\Docx\DocxReader;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::view('/', 'app');

// Sample subcontracts shipped with the challenge, read-only.
Route::get('/contracts', fn (SampleContracts $samples) => array_map(fn (string $name) => [
    'name' => $name,
    'url' => url('/contracts/'.$name),
], $samples->names()));

Route::get('/contracts/{file}', function (string $file, SampleContracts $samples) {
    $path = $samples->path($file) ?? abort(404);

    return response()->file($path, [
        'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    ]);
})->where('file', '[A-Za-z0-9._-]+\.docx');

// Paragraphs and runs of a sample's body, headers and footers.
Route::get('/contracts/{file}/structure', function (string $file, SampleContracts $samples, DocxReader $reader) {
    return response()->json($reader->read($samples->path($file) ?? abort(404)));
})->where('file', '[A-Za-z0-9._-]+\.docx');

// Local development only: receives a .docx exported by SuperDoc in the browser and keeps it in
// storage/app/private/exports, to inspect what the browser produced.
if (app()->environment('local')) {
    Route::post('/exports', function (Request $request) {
        $request->validate(['file' => ['required', 'file', 'max:20480']]);
        $name = now()->format('Ymd-His').'-'.preg_replace('/[^A-Za-z0-9._-]/', '', $request->file('file')->getClientOriginalName());
        $path = $request->file('file')->storeAs('exports', $name);

        return ['path' => storage_path('app/private/'.$path), 'bytes' => $request->file('file')->getSize()];
    });
}

// Named templates (T19): created from the person's own contracts, saved as JSON in storage/app/private/templates.
Route::post('/templates', CreateTemplate::class);
Route::get('/templates', ListTemplates::class);
Route::get('/templates/{id}', ShowTemplate::class)->where('id', '[a-z0-9]{26}');
Route::patch('/templates/{id}', RenameTemplate::class)->where('id', '[a-z0-9]{26}');
Route::delete('/templates/{id}', DeleteTemplate::class)->where('id', '[a-z0-9]{26}');
Route::get('/templates/{id}/files/{document}', DownloadTemplateSource::class)->where(['id' => '[a-z0-9]{26}', 'document' => '[0-9]+']);
Route::delete('/templates/{id}/files/{document}', RemoveFromTemplate::class)->where(['id' => '[a-z0-9]{26}', 'document' => '[0-9]+']);

// This job (screen 3): the form, the notes read into it, and how each value will be written.
Route::get('/templates/{id}/form', ShowJobForm::class)->where('id', '[a-z0-9]{26}');
Route::post('/templates/{id}/extract', ExtractJob::class)->where('id', '[a-z0-9]{26}');
Route::post('/templates/{id}/check', CheckJobValues::class)->where('id', '[a-z0-9]{26}');
Route::post('/templates/{id}/fill', PlanFill::class)->where('id', '[a-z0-9]{26}');

// Screen 5 (T25): the seven "ready to send" checks, run on the contract file the browser produced.
Route::post('/templates/{id}/ready', CheckReadiness::class)->where('id', '[a-z0-9]{26}');

// Screen 6 (T26): confirm the comparison with the earlier contracts, then download the checked contract, keep the choices as the template's standard, send for revision.
Route::post('/ready/{token}/confirm', ConfirmContract::class)->where('token', '[a-z0-9]{26}');
Route::get('/ready/{token}/download', DownloadContract::class)->where('token', '[a-z0-9]{26}');
Route::post('/ready/{token}/send', SendForRevision::class)->where('token', '[a-z0-9]{26}');
Route::post('/ready/{token}/add-to-template', AddToTemplate::class)->where('token', '[a-z0-9]{26}');
Route::post('/templates/{id}/standard', SaveStandard::class)->where('id', '[a-z0-9]{26}');
Route::get('/reviewers', ListReviewers::class);
Route::post('/reviewers', AddReviewer::class);
Route::delete('/reviewers', RemoveReviewer::class);
