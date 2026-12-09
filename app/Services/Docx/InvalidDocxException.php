<?php

namespace App\Services\Docx;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * A file that cannot be read as a Word document. The message is written for
 * the person who uploaded the file.
 */
final class InvalidDocxException extends RuntimeException
{
    public static function unreadable(string $name): self
    {
        return new self("“{$name}” could not be opened.");
    }

    public static function tooLarge(string $name, int $maxBytes): self
    {
        $mb = round($maxBytes / 1048576);

        return new self("“{$name}” is larger than {$mb} MB.");
    }

    public static function protectedOrLegacy(string $name): self
    {
        return new self("“{$name}” is password-protected or in the old .doc format. Remove the password or save it as .docx, then try again.");
    }

    public static function notWord(string $name): self
    {
        return new self("“{$name}” is not a Word document (.docx).");
    }

    public static function strict(string $name): self
    {
        return new self("“{$name}” was saved as “Strict Open XML”. Save it as a regular Word Document (.docx), then try again.");
    }

    public static function damaged(string $name, string $part): self
    {
        return new self("“{$name}” is damaged ({$part} cannot be read). Open it in Word, save it again, then try again.");
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], 422);
    }
}
