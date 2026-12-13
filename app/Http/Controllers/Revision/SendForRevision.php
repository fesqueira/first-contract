<?php

namespace App\Http\Controllers\Revision;

use App\Http\Controllers\Controller;
use App\Services\Ready\PreparedContracts;
use App\Services\Revision\ReviewerList;
use App\Services\Revision\RevisionSender;
use App\Services\Templates\TemplateRepository;
use Illuminate\Http\Request;

/** POST /ready/{token}/send: sends the checked contract for revision to the selected reviewers. */
final class SendForRevision extends Controller
{
    public function __invoke(string $token, Request $request, PreparedContracts $prepared, TemplateRepository $templates, ReviewerList $reviewers, RevisionSender $sender): array
    {
        $about = $prepared->about($token) ?? abort(404);
        abort_unless($about['ready'], 409, 'This contract has not passed every check: it cannot be sent.');
        abort_unless(isset($about['confirmed_at']), 409, 'Confirm the contract before sending it.');
        $template = $templates->find($about['template']) ?? abort(404);
        $data = $request->validate([
            'emails' => ['required', 'array', 'min:1'], 'emails.*' => ['string'],
            'flags' => ['sometimes', 'array'], 'flags.*' => ['integer'],
            'wording' => ['sometimes', 'array'], 'wording.*' => ['integer', 'min:0'],
        ], ['emails.required' => 'Select at least one email.', 'emails.min' => 'Select at least one email.']);

        $registered = $reviewers->all();
        foreach ($data['emails'] as $email) {
            if (! $reviewers->contains($registered, $email)) {
                abort(422, "{$email} is not registered.");
            }
        }

        return $sender->send($template, $prepared->path($token), $about['title'], $about['name'], array_values(array_unique($data['emails'])), array_map('intval', $data['flags'] ?? []), $data['wording'] ?? []);
    }
}
