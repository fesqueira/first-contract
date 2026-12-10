<?php

namespace App\Http\Controllers\Templates;

use App\Http\Controllers\Controller;
use App\Services\Templates\TemplateRepository;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** GET /templates/{id}/files/{document}: the template's copy of one of the uploaded contracts. */
final class DownloadTemplateSource extends Controller
{
    public function __invoke(string $id, int $document, TemplateRepository $templates): BinaryFileResponse
    {
        $template = $templates->find($id) ?? abort(404);
        $file = $template->documents[$document]['file'] ?? abort(404);

        return response()->file($templates->sourcePath($id, $file), [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ]);
    }
}
