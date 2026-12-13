<?php

namespace App\Http\Controllers\Templates;

use App\Http\Controllers\Controller;
use App\Services\Ready\PreparedContracts;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** GET /ready/{token}/download: the checked contract, only once all seven checks have passed and Renee confirmed it. */
final class DownloadContract extends Controller
{
    public function __invoke(string $token, PreparedContracts $prepared): BinaryFileResponse
    {
        $about = $prepared->about($token) ?? abort(404);
        abort_unless($about['ready'], 409, 'This contract has not passed every check: it cannot be downloaded.');
        abort_unless(isset($about['confirmed_at']), 409, 'Confirm the contract before downloading it.');

        return response()->download($prepared->path($token), $about['name'], [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ]);
    }
}
