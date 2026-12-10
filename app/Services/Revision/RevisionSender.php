<?php

namespace App\Services\Revision;

use App\Mail\ContractForRevision;
use App\Services\Templates\StoredTemplate;
use App\Services\Wording\WordingDifference;
use Illuminate\Support\Facades\Mail;

/**
 * "Send for revision" (T26): the checked contract goes by email to the reviewers Renee selected, with
 * every clause she flagged named, the wording this contract uses and the other versions her earlier
 * contracts had. Without mail settings the app writes the email to its log (MAIL_MAILER=log).
 */
final class RevisionSender
{
    public function __construct(private readonly ClauseTitle $titles = new ClauseTitle) {}

    /**
     * @param  list<string>  $emails
     * @param  list<int>  $flags  rows of the flagged clauses
     * @param  array<int|string, int>  $wording  chosen variant, by row
     * @return array{sent_to: list<string>, sent_at: string, clauses: list<string>}
     */
    public function send(StoredTemplate $template, string $path, string $title, string $fileName, array $emails, array $flags, array $wording): array
    {
        $clauses = [];
        foreach ($template->wording as $difference) {
            if (! in_array($difference->row, $flags, true)) {
                continue;
            }
            $chosen = $wording[$difference->row] ?? $this->variantIn($difference, $template->base);
            $others = [];
            foreach ($difference->variants as $i => $variant) {
                if ($i !== $chosen) {
                    $others[] = [
                        'text' => $variant->text,
                        'documents' => array_map(fn (int $d) => $template->documents[$d]['name'], $variant->documents),
                    ];
                }
            }
            $clauses[] = [
                'title' => $this->titles->of($difference),
                'chosen' => $difference->variants[$chosen]->text ?? null,
                'others' => $others,
            ];
        }

        Mail::to($emails)->send(new ContractForRevision($title, $template->name, $clauses, $path, $fileName));

        return ['sent_to' => $emails, 'sent_at' => now()->toIso8601String(), 'clauses' => array_column($clauses, 'title')];
    }

    private function variantIn(WordingDifference $difference, int $document): int
    {
        foreach ($difference->variants as $i => $variant) {
            if (in_array($document, $variant->documents, true)) {
                return $i;
            }
        }

        return 0;
    }
}
