<?php

namespace App\Http\Controllers\Revision;

use App\Http\Controllers\Controller;
use App\Services\Revision\ReviewerList;
use Illuminate\Http\Request;

/** DELETE /reviewers: takes an email off the list. */
final class RemoveReviewer extends Controller
{
    public function __invoke(Request $request, ReviewerList $reviewers): array
    {
        $data = $request->validate(['email' => ['required', 'string', 'max:254']]);

        return ['emails' => $reviewers->remove($data['email'])];
    }
}
