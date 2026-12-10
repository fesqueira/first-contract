<?php

namespace App\Services\Ready;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Contract files sent from the browser to be checked, kept under storage/app/private/prepared until
 * downloaded. The file checked is the file downloaded: nothing is changed in between. Files older than
 * a day are removed, with what is known about them.
 */
final class PreparedContracts
{
    private const FOLDER = 'prepared';

    private const KEEP_SECONDS = 86400;

    public function __construct(private readonly Filesystem $disk) {}

    public function store(UploadedFile $file): string
    {
        $this->prune();
        $token = Str::lower((string) Str::ulid());
        $this->disk->putFileAs(self::FOLDER, $file, "{$token}.docx");

        return $token;
    }

    /**
     * What is known about a checked file: its template, the name to download it under, and whether all
     * seven checks passed. Only a file that passed can be downloaded or sent.
     *
     * @param  array{template: string, name: string, title: string, ready: bool}  $about
     */
    public function describe(string $token, array $about): void
    {
        $this->disk->put(self::FOLDER."/{$token}.json", json_encode($about, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /** @return array{template: string, name: string, title: string, ready: bool}|null */
    public function about(string $token): ?array
    {
        $file = self::FOLDER."/{$token}.json";
        if ($this->path($token) === null || ! $this->disk->exists($file)) {
            return null;
        }

        return json_decode($this->disk->get($file), true, flags: JSON_THROW_ON_ERROR);
    }

    public function path(string $token): ?string
    {
        $file = self::FOLDER."/{$token}.docx";

        return preg_match('/^[a-z0-9]{26}$/', $token) && $this->disk->exists($file) ? $this->disk->path($file) : null;
    }

    private function prune(): void
    {
        foreach ($this->disk->files(self::FOLDER) as $file) {
            if ($this->disk->lastModified($file) < time() - self::KEEP_SECONDS) {
                $this->disk->delete($file);
            }
        }
    }
}
