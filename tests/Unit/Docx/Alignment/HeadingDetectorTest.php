<?php

/*
 * T11 specification: which paragraphs start an article, and the title used to match
 * the same article across files (the number is left out, so renumbered articles still match).
 */

use App\Services\Docx\Alignment\HeadingDetector;
use App\Services\Docx\Data\Paragraph;

beforeEach(fn () => class_exists(HeadingDetector::class) || $this->markTestSkipped('T11: paragraph alignment is not built yet.'));

function headingCandidate(string $text, ?string $style = null): Paragraph
{
    return new Paragraph(0, $text, [], '/w:document/w:body/w:p[1]', $style);
}

it('reads the title of an article heading', function (string $text, string $title) {
    expect(HeadingDetector::title(headingCandidate($text)))->toBe($title);
})->with([
    ['ARTICLE 1. SCOPE OF WORK', 'SCOPE OF WORK'],
    ['ARTICLE 12: GOVERNING LAW', 'GOVERNING LAW'],
    ['Article IV – Payment', 'PAYMENT'],
    ['ARTICLE 3 - TIME', 'TIME'],
    ['SECTION 5. INSURANCE', 'INSURANCE'],
    ['  ARTICLE 2.   CONTRACT   SUM  ', 'CONTRACT SUM'],
    ['ARTICLE 6. INDEMNIFICATION.', 'INDEMNIFICATION'],
]);

it('reads the title of a paragraph styled as a heading', function (string $text, string $style, string $title) {
    expect(HeadingDetector::title(headingCandidate($text, $style)))->toBe($title);
})->with([
    ['Payment Terms', 'Heading1', 'PAYMENT TERMS'],
    ['4. Payment Terms', 'Heading1', 'PAYMENT TERMS'],
    ['Insurance', 'Heading2', 'INSURANCE'],
    ['ARTICLE 7. NOTICES', 'Heading1', 'NOTICES'],
]);

it('does not treat ordinary paragraphs as headings', function (string $text, ?string $style = null) {
    expect(HeadingDetector::title(headingCandidate($text, $style)))->toBeNull();
})->with([
    'a numbered clause' => ['4.1 Subcontractor shall submit monthly applications for payment.'],
    'a sentence that mentions an article' => ['Article 4 of the prime contract applies to this Subcontract.'],
    'the document title' => ['SUBCONTRACT AGREEMENT'],
    'a bold label in a table' => ['Project Number'],
    'an empty paragraph' => [''],
    'the word alone' => ['ARTICLE'],
    'a normal style' => ['Payment Terms', 'Normal'],
]);
