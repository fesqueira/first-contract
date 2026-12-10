<?php

namespace App\Http\Controllers\Templates;

use App\Http\Controllers\Controller;
use App\Services\Contracts\SampleContracts;
use App\Services\Templates\TemplateCreator;
use App\Services\Templates\TemplateRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/**
 * POST /templates: "Create a template". Takes the person's contracts (files[], at least two) and an
 * optional name, or samples=1 to use the challenge's sample contracts.
 */
final class CreateTemplate extends Controller
{
    public function __invoke(Request $request, TemplateCreator $creator, TemplateRepository $templates, SampleContracts $samples): JsonResponse
    {
        $request->validate([
            'name' => ['nullable', 'string', 'max:120'],
            'samples' => ['nullable', 'boolean'],
            'files' => ['required_without:samples', 'array', 'min:2', 'max:20'],
            'files.*' => ['file', 'max:'.(int) (config('contracts.max_file_bytes') / 1024)],
        ], [
            'files.required_without' => 'Upload at least two of your contracts of this kind.',
            'files.min' => 'A template needs at least two of your contracts, so the product can see what changes between them.',
        ]);

        $files = $request->boolean('samples')
            ? array_map(fn (string $name) => ['path' => $samples->path($name), 'name' => $name], $samples->names())
            : array_map(fn (UploadedFile $file) => ['path' => $file->getRealPath(), 'name' => $file->getClientOriginalName()], $request->file('files'));

        $template = $creator->create($request->input('name'), $files);

        return response()->json($templates->raw($template->id), 201);
    }
}
