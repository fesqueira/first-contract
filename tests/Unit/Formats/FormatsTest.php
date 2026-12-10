<?php

use App\Services\Formats\Casing;
use App\Services\Formats\DateFormat;
use App\Services\Formats\FormatCatalog;
use App\Services\Formats\MoneyFiguresFormat;
use App\Services\Formats\MoneyWordsFormat;
use App\Services\Formats\PercentFormat;
use App\Services\Formats\TextFormat;
use App\Services\Formats\TypedValue;

function day(string $ymd): TypedValue
{
    return TypedValue::date(new DateTimeImmutable($ymd));
}

it('writes and reads dates in each pattern', function (string $pattern, string $text) {
    $format = new DateFormat($pattern);

    expect($format->render(day('2026-03-09')))->toBe($text)
        ->and($format->parse($text)->value)->toBe('2026-03-09');
})->with([
    ['F j, Y', 'March 9, 2026'],
    ['m/d/Y', '03/09/2026'],
    ['n/j/Y', '3/9/2026'],
    ['M. j, Y', 'Mar. 9, 2026'],
    ['Y-m-d', '2026-03-09'],
]);

it('only reads a date written exactly in its pattern', function (string $pattern, string $text) {
    expect((new DateFormat($pattern))->parse($text))->toBeNull();
})->with([
    ['F j, Y', 'March 09, 2026'],
    ['F j, Y', 'March 9 2026'],
    ['m/d/Y', '3/9/2026'],
    ['m/d/Y', '02/30/2026'],
    ['m/d/Y', '13/01/2026'],
]);

it('writes amounts in figures, with or without cents', function () {
    $amount = TypedValue::money(63800000);

    expect((new MoneyFiguresFormat(true))->render($amount))->toBe('$638,000.00')
        ->and((new MoneyFiguresFormat(false))->render($amount))->toBe('$638,000')
        ->and((new MoneyFiguresFormat(false))->render(TypedValue::money(63800050)))->toBeNull()
        ->and((new MoneyFiguresFormat(true))->parse('$1,284,500.00')->cents())->toBe(128450000)
        ->and((new MoneyFiguresFormat(true))->parse('$638,000'))->toBeNull()
        ->and((new MoneyFiguresFormat(true))->parse('$1284500.00'))->toBeNull();
});

it('writes amounts in words like the contracts do', function () {
    $format = new MoneyWordsFormat(Casing::Title, true);

    expect($format->render(TypedValue::money(95620000)))->toBe('Nine Hundred Fifty-Six Thousand Two Hundred and 00/100 Dollars')
        ->and($format->render(TypedValue::money(63800075)))->toBe('Six Hundred Thirty-Eight Thousand and 75/100 Dollars')
        ->and($format->parse('Four Hundred Twelve Thousand Seven Hundred Fifty and 00/100 Dollars')->cents())->toBe(41275000)
        ->and((new MoneyWordsFormat(Casing::Upper, true))->render(TypedValue::money(100)))->toBe('ONE AND 00/100 DOLLARS')
        ->and((new MoneyWordsFormat(Casing::Lower, false))->render(TypedValue::money(60000)))->toBe('six hundred dollars');
});

it('only reads amounts in words written exactly that way', function (string $text) {
    expect((new MoneyWordsFormat(Casing::Title, true))->parse($text))->toBeNull();
})->with([
    'lowercase' => 'nine hundred and 00/100 dollars',
    'not a number' => 'Nine Hundreds and 00/100 Dollars',
    'no cents' => 'Nine Hundred Dollars',
    'missing hyphen' => 'Fifty Six and 00/100 Dollars',
]);

it('writes percentages in words and figures', function () {
    $format = new PercentFormat(PercentFormat::WORDS_AND_FIGURES);

    expect($format->render(TypedValue::percent('5')))->toBe('five percent (5%)')
        ->and($format->parse('ten percent (10%)')->value)->toBe('10')
        ->and($format->render(TypedValue::percent('12.5')))->toBeNull()
        ->and((new PercentFormat(PercentFormat::FIGURES))->render(TypedValue::percent('12.50')))->toBe('12.5%')
        ->and((new PercentFormat(PercentFormat::FIGURES_WORD))->parse('10 percent')->value)->toBe('10');
});

it('refuses a percentage whose words and figures disagree, and says what each half says', function () {
    expect((new PercentFormat(PercentFormat::WORDS_AND_FIGURES))->parse('ten percent (5%)'))->toBeNull()
        ->and(PercentFormat::wordsAndFigures('ten percent (5%)'))->toBe([10, '5']);
});

it('writes text as written or in capitals', function () {
    expect((new TextFormat(true))->render(TypedValue::text('Bayside Concrete Co.')))->toBe('BAYSIDE CONCRETE CO.')
        ->and((new TextFormat)->render(TypedValue::text('Bayside Concrete Co.')))->toBe('Bayside Concrete Co.');
});

it('refuses to write a value of another kind', function () {
    expect((new DateFormat('F j, Y'))->render(TypedValue::money(100)))->toBeNull()
        ->and((new MoneyFiguresFormat(true))->render(TypedValue::text('100')))->toBeNull()
        ->and((new TextFormat)->render(day('2026-03-09')))->toBeNull();
});

it('finds every format again by its name, as stored in the template', function () {
    $catalog = new FormatCatalog;
    foreach ([...$catalog->typed(), new TextFormat(false), new TextFormat(true)] as $format) {
        expect($catalog->byName($format->name()))->toEqual($format)
            ->and(json_encode($format))->toBe(json_encode($format->name()));
    }
    expect(fn () => $catalog->byName('date:nonsense'))->toThrow(InvalidArgumentException::class);
});

it('stores values by meaning', function () {
    expect(TypedValue::percent('05.50')->value)->toBe('5.5')
        ->and(TypedValue::percent('0.50')->value)->toBe('0.5')
        ->and(TypedValue::percent('000')->value)->toBe('0')
        ->and(TypedValue::percent('10.00')->value)->toBe('10')
        ->and(TypedValue::percent('10')->equals(TypedValue::percent('10.0')))->toBeTrue()
        ->and(fn () => TypedValue::money(-1))->toThrow(InvalidArgumentException::class)
        ->and(fn () => TypedValue::percent('ten'))->toThrow(InvalidArgumentException::class);
});
