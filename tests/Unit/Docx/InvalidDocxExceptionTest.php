<?php

use App\Services\Docx\InvalidDocxException;

it('writes messages for the person who uploaded the file', function (InvalidDocxException $e, string $message) {
    expect($e->getMessage())->toBe($message);
})->with([
    'unreadable' => [fn () => InvalidDocxException::unreadable('a.docx'), '“a.docx” could not be opened.'],
    'too large' => [fn () => InvalidDocxException::tooLarge('a.docx', 20 * 1024 * 1024), '“a.docx” is larger than 20 MB.'],
    'protected' => [fn () => InvalidDocxException::protectedOrLegacy('a.docx'), '“a.docx” is password-protected or in the old .doc format. Remove the password or save it as .docx, then try again.'],
    'not Word' => [fn () => InvalidDocxException::notWord('a.docx'), '“a.docx” is not a Word document (.docx).'],
    'strict' => [fn () => InvalidDocxException::strict('a.docx'), '“a.docx” was saved as “Strict Open XML”. Save it as a regular Word Document (.docx), then try again.'],
    'damaged' => [fn () => InvalidDocxException::damaged('a.docx', 'word/header1.xml'), '“a.docx” is damaged (word/header1.xml cannot be read). Open it in Word, save it again, then try again.'],
]);

it('renders as a 422 JSON response', function () {
    $response = InvalidDocxException::notWord('a.docx')->render();

    expect($response->getStatusCode())->toBe(422)
        ->and($response->getData(true))->toBe(['message' => '“a.docx” is not a Word document (.docx).']);
});
