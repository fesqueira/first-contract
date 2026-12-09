<?php

namespace App\Services\Contracts;

/**
 * The sample .docx contracts in the samples folder.
 */
final class SampleContracts
{
    public function __construct(private readonly string $directory) {}

    /** @return list<string> file names, sorted */
    public function names(): array
    {
        $names = array_map('basename', glob($this->directory.'/*.docx') ?: []);
        sort($names);

        return $names;
    }

    /** Absolute path of a sample, or null when there is no sample with that exact name. */
    public function path(string $name): ?string
    {
        // Only plain names listed in the folder are accepted: no paths, no "..".
        return in_array($name, $this->names(), true) ? $this->directory.'/'.$name : null;
    }
}
