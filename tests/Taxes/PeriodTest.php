<?php

declare(strict_types=1);

use GeorgianTax\Domain\Asset\Asset;
use GeorgianTax\Domain\Asset\AssetType;
use GeorgianTax\Domain\Period;
use GeorgianTax\Engine\Periods;
use Mchekhashvili\Money\Money;

test('a period reads as the Code says it and counts from the next day', function () {
    expect(Period::days(180)->describe())->toBe('180 calendar days')
        ->and((string) Period::days(180))->toBe('180 days')
        ->and((string) new Period(1, 'years'))->toBe('1 year')
        ->and(new Period(6, 'months')->describe())->toBe('6 months')
        ->and(Period::days(180)->after(new DateTimeImmutable('2026-10-30 15:00'))->format('Y-m-d H:i'))->toBe('2027-04-28 00:00');
});

test('a period in months or years ends on the same day of its last month, or that month\'s last day (3.3–3.4)', function () {
    $after = fn (int $length, string $unit, string $from) => new Period($length, $unit)->after(new DateTimeImmutable($from))->format('Y-m-d');

    expect($after(3, 'months', '2026-10-30'))->toBe('2027-01-30')
        ->and($after(3, 'months', '2026-11-30'))->toBe('2027-02-28')
        ->and($after(3, 'months', '2027-11-30'))->toBe('2028-02-29')
        ->and($after(1, 'months', '2027-01-31'))->toBe('2027-02-28')
        ->and($after(1, 'years', '2028-02-29'))->toBe('2029-02-28')
        ->and($after(2, 'years', '2026-10-30'))->toBe('2028-10-30');
});

test('an asset is held longer than a period in months from its last month\'s last day when the day is missing', function () {
    $car = new Asset(AssetType::Car, new DateTimeImmutable('2026-08-31'), Money::GEL(10_000));
    $six = new Period(6, 'months');

    expect($car->heldLongerThan($six, new DateTimeImmutable('2027-02-28')))->toBeFalse()
        ->and($car->heldLongerThan($six, new DateTimeImmutable('2027-03-01')))->toBeTrue();
});

test('a period has a known unit and is not negative', function () {
    expect(fn () => new Period(-1, 'days'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new Period(3, 'weeks'))->toThrow(InvalidArgumentException::class, 'weeks');
});

test('the law file gives each tax its periods', function () {
    $periods = Periods::standard();

    expect((string) $periods->of('income', '82.1.ვ.ა'))->toBe('2 years')
        ->and((string) $periods->of('income', '82.1.ვ.ბ'))->toBe('6 months')
        ->and((string) $periods->of('excise', '189.8'))->toBe('180 days')
        ->and((string) $periods->of('import', '198.3'))->toBe('180 days')
        ->and((string) $periods->of('vat', '181.6.ბ'))->toBe('3 months')
        ->and($periods->of('import', '189.8'))->toBeNull()
        ->and($periods->of('vat', '177.6'))->toBeNull();
});
