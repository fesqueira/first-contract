<?php

namespace App\Services\Revision;

use Illuminate\Contracts\Filesystem\Filesystem;

/**
 * The people a contract is sent to for revision (the company's lawyers), registered once and kept for
 * every next contract: one email per line in storage/app/private/reviewers.txt.
 */
final class ReviewerList
{
    private const FILE = 'reviewers.txt';

    public function __construct(private readonly Filesystem $disk) {}

    /** @return list<string> in the order they were registered */
    public function all(): array
    {
        if (! $this->disk->exists(self::FILE)) {
            return [];
        }
        $emails = [];
        foreach (preg_split('/\R/', (string) $this->disk->get(self::FILE)) as $line) {
            $email = trim($line);
            if (filter_var($email, FILTER_VALIDATE_EMAIL) && ! $this->contains($emails, $email)) {
                $emails[] = $email;
            }
        }

        return $emails;
    }

    /** @return list<string> */
    public function add(string $email): array
    {
        $emails = $this->all();
        if (! $this->contains($emails, $email)) {
            $emails[] = trim($email);
            $this->write($emails);
        }

        return $emails;
    }

    /** @return list<string> */
    public function remove(string $email): array
    {
        $emails = array_values(array_filter($this->all(), fn (string $e) => mb_strtolower($e) !== mb_strtolower(trim($email))));
        $this->write($emails);

        return $emails;
    }

    /** @param  list<string>  $emails */
    public function contains(array $emails, string $email): bool
    {
        return in_array(mb_strtolower(trim($email)), array_map('mb_strtolower', $emails), true);
    }

    private function write(array $emails): void
    {
        $this->disk->put(self::FILE, $emails === [] ? '' : implode("\n", $emails)."\n");
    }
}
