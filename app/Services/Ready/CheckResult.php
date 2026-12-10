<?php

namespace App\Services\Ready;

/**
 * One line of the "ready to send" list (section 2): what was checked, in Renee's words, and what is
 * wrong when it fails. A check passes only when it found nothing wrong.
 */
final readonly class CheckResult
{
    /**
     * @param  list<string>  $passed  what was confirmed, one line each
     * @param  list<string>  $problems  what is wrong, one line each
     */
    public function __construct(
        public string $id,
        public string $title,
        public array $passed = [],
        public array $problems = [],
    ) {}

    public function ok(): bool
    {
        return $this->problems === [];
    }

    /** @return array{id: string, title: string, ok: bool, passed: list<string>, problems: list<string>} */
    public function toArray(): array
    {
        return ['id' => $this->id, 'title' => $this->title, 'ok' => $this->ok(), 'passed' => $this->passed, 'problems' => $this->problems];
    }
}
