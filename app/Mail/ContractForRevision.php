<?php

namespace App\Mail;

use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The contract, sent to the company's lawyers for revision, with the clauses Renee flagged. */
final class ContractForRevision extends Mailable
{
    /**
     * @param  list<array{title: string, chosen: ?string, others: list<array{text: ?string, documents: list<string>}>}>  $clauses  null text: the clause is not there
     */
    public function __construct(
        public readonly string $title,
        public readonly string $templateName,
        public readonly array $clauses,
        private readonly string $path,
        private readonly string $fileName,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "For revision: {$this->title}");
    }

    public function content(): Content
    {
        return new Content(text: 'mail.revision');
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return [Attachment::fromPath($this->path)->as($this->fileName)->withMime('application/vnd.openxmlformats-officedocument.wordprocessingml.document')];
    }
}
