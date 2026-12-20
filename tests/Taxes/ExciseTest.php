<?php

declare(strict_types=1);

use GeorgianTax\Domain\Event\AcquireForMaturing;
use GeorgianTax\Domain\Event\Import;
use GeorgianTax\Domain\Event\Pay;
use GeorgianTax\Domain\Event\Refund;
use GeorgianTax\Domain\Event\ReexportVehicle;
use GeorgianTax\Domain\Goods\Commodity;
use GeorgianTax\Domain\Goods\ExciseEvidence;
use GeorgianTax\Domain\Goods\ExciseInput;
use GeorgianTax\Domain\Goods\ImportRelief;
use GeorgianTax\Domain\Income\IncomeKind as K;
use GeorgianTax\Domain\Income\Place;
use GeorgianTax\Domain\Income\SupplyCategory;
use GeorgianTax\Domain\Party\Party;
use GeorgianTax\Domain\Party\Status;
use Mchekhashvili\TaxLegislation\Engine\Outcome\Collection;
use Mchekhashvili\TaxLegislation\Engine\Outcome\ExemptWithCredit;
use Mchekhashvili\TaxLegislation\Engine\Outcome\Levied;
use Mchekhashvili\TaxLegislation\Engine\Outcome\NotTaxable;
use Mchekhashvili\TaxLegislation\Engine\Outcome\Taxable;
use Mchekhashvili\TaxLegislation\Engine\Outcome\Unresolved;
use GeorgianTax\Excise\Excise;
use GeorgianTax\Excise\Rate\Calls;
use Mchekhashvili\TaxLegislation\Law\Article;
use GeorgianTax\Tests\Support\ExciseCase;
use Mchekhashvili\Money\Money;

/** One test per row of the excise section of docs/CATALOGUE.md. */
uses(ExciseCase::class);

/* ── Who pays, on what ── */

test('no goods no excise', function () {
    $this->assertNotTaxable($this->excise(new Pay($this->shop, $this->importer, K::ServiceFee, Money::GEL(100), $this->today)), '183');
});

test('non excise goods are not taxable', function () {
    $this->assertNotTaxable($this->excise($this->import(new Commodity('0901 21', 100))), '188');
});

test('reseller pays no excise', function () {
    $sale = $this->sell($this->shop, new Commodity('2208 30', 10, alcoholPercent: 40));

    $this->assertNotTaxable($this->excise($sale), '182–184');
});

test('producer supply is due by the 15th of next month', function () {
    $duty = $this->excise($this->sell($this->producer, new Commodity('2208 30', 10, alcoholPercent: 40)));

    $this->assertLevied($duty, '188¹.1', 90);
    $this->assertSame(Collection::MonthlyDeclaration, $duty->collection);
    $this->assertSame('2026-11-15', $duty->due->format('Y-m-d'));
});

test('import pays at customs', function () {
    $duty = $this->excise($this->import(new Commodity('2710 12', 2)));

    $this->assertLevied($duty, '188.1', 1000);
    $this->assertSame(Collection::AtCustoms, $duty->collection);
    $this->assertSame('importer', $duty->taxpayer->id);
});

test('excise joins the vat base on import', function () {
    $report = $this->engine->process($this->import(new Commodity('2710 12', 2), customs: 4000));
    $vat = $report->for('vat');

    $this->assertInstanceOf(Taxable::class, $vat);
    $this->assertSame((4000 + 1000) * 18, $vat->amount->minor);
});

/* ── Exemptions (194) ── */

test('export is exempt with credit', function () {
    $sale = new Pay(Party::foreignCompany('buyer', 'DE'), $this->producer, K::GoodsSupply, Money::GEL(5000), $this->today,
        Place::exportTo('DE'), commodity: new Commodity('2208 20', 100, alcoholPercent: 40));

    $this->assertInstanceOf(ExemptWithCredit::class, $this->excise($sale));
    $this->assertSame('194.6.ა', $this->excise($sale)->basis()->ref);
});

test('duty free supply is exempt with credit', function () {
    $sale = new Pay($this->shop, $this->producer, K::GoodsSupply, Money::GEL(500), $this->today,
        supply: SupplyCategory::DutyFree, commodity: new Commodity('2208 30', 10, alcoholPercent: 40));

    $outcome = $this->excise($sale);
    $this->assertInstanceOf(ExemptWithCredit::class, $outcome);
    $this->assertSame('194.6.ბ', $outcome->basis()->ref);
});

test('electric left hand drive car is exempt', function () {
    $this->assertExempt($this->excise($this->import(new Commodity('8703 80', electric: true))), '194.5.ლ');
});

test('fuel in the tank is exempt', function () {
    $this->assertExempt($this->excise($this->import(new Commodity('2710 19 43', 0.05), relief: ImportRelief::FuelInVehicleTank)), '194.5.გ');
});

test('postal relief has no value limit for excise', function () {
    // 194.5.ბ¹ sets quantities only (4 litres of alcohol); the 300 GEL of 199.დ.ვ is import tax's
    $bottle = $this->import(new Commodity('2208 30', 1, alcoholPercent: 40), customs: 400, relief: ImportRelief::PostalSmall);

    $this->assertExempt($this->excise($bottle), '194.5.ბ¹');
});

test('passenger allowance relieves the tobacco and alcohol it lists', function () {
    // 194.5.ბ: cigarettes, cigars, 2404 11/12/19 9…; ბ²: alcoholic drinks, undenatured ethyl alcohol of 80% and over
    $this->assertExempt($this->excise($this->import(new Commodity('2402 20 900 00', 200), relief: ImportRelief::TravellerAllowance)), '194.5.ბ–ბ²');
    $this->assertExempt($this->excise($this->import(new Commodity('2208 30', 1, alcoholPercent: 40), relief: ImportRelief::TravellerAllowance)), '194.5.ბ–ბ²');
    $this->assertExempt($this->excise($this->import(new Commodity('2207 10', 1, alcoholPercent: 96), relief: ImportRelief::TravellerAllowance)), '194.5.ბ–ბ²');
});

test('passenger and postal allowances do not reach other excise goods', function () {
    // 194.5.ბ–ბ² list tobacco and alcohol only: a car or fuel tagged with them pays
    $car = new Commodity('8703 23', 1, engineCc: 2000, yearMade: 2019);

    $this->assertInstanceOf(Levied::class, $this->excise($this->import($car, relief: ImportRelief::TravellerAllowance)));
    $this->assertInstanceOf(Levied::class, $this->excise($this->import($car, relief: ImportRelief::PostalSmall)));
    $this->assertLevied($this->excise($this->import(new Commodity('2710 19 43', 10), relief: ImportRelief::TravellerAllowance)), '188.1', 4000);
    // ბ¹'s "4 litres of alcoholic drink" is not undenatured ethyl alcohol, which ბ² names beside the drinks
    $this->assertInstanceOf(Levied::class, $this->excise($this->import(new Commodity('2207 10', 1, alcoholPercent: 96), relief: ImportRelief::PostalSmall)));
});

test('relocation relieves a passenger car only', function () {
    $car = new Commodity('8703 23', 1, engineCc: 2000, yearMade: 2019);
    $whisky = new Commodity('2208 30', 1, alcoholPercent: 40);

    $this->assertExempt($this->excise($this->import($car, relief: ImportRelief::Relocation)), '194.5.თ');
    $this->assertExempt($this->excise($this->import($car, 40_000, ImportRelief::ReturningDiplomat)), '194.5.თ');
    $this->assertInstanceOf(Levied::class, $this->excise($this->import($whisky, relief: ImportRelief::Relocation)));
});

test('a returning resident car pays excise', function () {
    // 199.დ.დ's 15,000 GEL excludes chapter 87; only a returning diplomat's car is under 194.5.თ
    $car = new Commodity('8703 23', 1, engineCc: 2000, yearMade: 2019);

    $this->assertLevied($this->excise($this->import($car, 10_000, ImportRelief::ReturningResident)), '188.13', 9000);
});

/* ── Cars (188.9–18) ── */

test('new car at 150 per cc', function () {
    $this->assertLevied($this->excise($this->car(engineCc: 2000, yearMade: 2022)), '188.12', 3000);
});

test('car over six years at 450 per cc', function () {
    $this->assertLevied($this->excise($this->car(engineCc: 2000, yearMade: 2019)), '188.13', 9000);
});

test('right hand drive triples the rate', function () {
    $this->assertLevied($this->excise($this->car(engineCc: 2000, yearMade: 2019, rightHandDrive: true)), '188.16', 27_000);
});

test('young left hand hybrid is 60 percent less', function () {
    $this->assertLevied($this->excise($this->car(engineCc: 2000, yearMade: 2023, hybrid: true)), '188.14', 1200);
});

test('old hybrid gets no reduction', function () {
    $this->assertLevied($this->excise($this->car(engineCc: 2000, yearMade: 2015, hybrid: true)), '188.13', 9000);
});

test('classic car at 1 per cc', function () {
    $this->assertLevied($this->excise($this->car(engineCc: 3000, yearMade: 1975, classicCar: true)), '188.10', 3000);
});

test('sports car is flat 100', function () {
    $this->assertLevied($this->excise($this->car(engineCc: 5000, yearMade: 2024, sportsCar: true)), '188.9', 100);
});

test('right hand electric car is flat 3000', function () {
    $this->assertLevied($this->excise($this->car(electric: true, rightHandDrive: true)), '188.17', 3000);
});

test('car without year cannot be computed', function () {
    $this->assertNotTaxable($this->excise($this->car(engineCc: 2000)), '188.18');
});

/* ── Motorcycles (188.1) ── */

test('motorcycle rate follows age', function () {
    $this->assertLevied($this->excise($this->import(new Commodity('8711 20', engineCc: 250, yearMade: 2026))), '188.1', 375);
    $this->assertLevied($this->excise($this->import(new Commodity('8711 20', engineCc: 250, yearMade: 2023))), '188.1', 175);
    $this->assertLevied($this->excise($this->import(new Commodity('8711 20', engineCc: 250, yearMade: 2000))), '188.1', 600);
});

test('a side-car on its own is not excise goods', function () {
    // 188.1 row 4¹: "8711 (გარდა 8711 სასაქონლო პოზიციით გათვალისწინებული ეტლისა)"
    $outcome = $this->excise($this->import(new Commodity('8711 90', sideCar: true)));

    $this->assertNotTaxable($outcome, '188.1');
    expect($outcome->reason)->toContain('side-car');
});

test('a motorcycle of 8711 90 is still taxed', function () {
    $this->assertLevied($this->excise($this->import(new Commodity('8711 90', engineCc: 250, yearMade: 2023))), '188.1', 175);
});

test('a side-car flag outside heading 8711 changes nothing', function () {
    $this->assertNotTaxable($this->excise($this->import(new Commodity('8714 10', sideCar: true))), '188');
});

/* ── Tobacco (188.1, 188.1¹) ── */

test('cigarettes pay specific plus 20 percent of retail', function () {
    // 10,000 sticks = 500 packs: 500 × 2.75 + 500 × 8 × 20% = 1,375 + 800
    $this->assertLevied($this->excise($this->import(new Commodity('2402 20', 10_000, retailPricePer20: 8))), '188.1¹.ა', 2175);
});

test('local quota cigarettes', function () {
    $c = new Commodity('2402 20', 10_000, retailPricePer20: 8, localQuotaCigarettes: true);

    // 500 × 1.30 + 500 × 8 × 15% = 650 + 600
    $this->assertLevied($this->excise($this->sell(Party::company('factory', Status::ExciseProducer), $c)), '188.1¹.ა¹', 1250);
});

test('cigarillos pay 30 percent of retail', function () {
    // 200 sticks = 10 packs: 10 × 2.40 + 10 × 10 × 30%
    $this->assertLevied($this->excise($this->import(new Commodity('2402 10 000 02', 200, retailPricePer20: 10))), '188.1¹.გ', 54);
});

test('in 2025 cigarettes, heated tobacco and cigarillos pay Law 134 rates plus 30 percent', function () {
    $this->today = new DateTimeImmutable('2025-06-01');

    // 500 packs × 1.90 + 500 × 8 × 30% = 950 + 1,200
    $this->assertLevied($this->excise($this->import(new Commodity('2402 20', 10_000, retailPricePer20: 8))), '188.1¹.ა', 2150);
    // 500 × 1.85 + 500 × 8 × 30% = 925 + 1,200
    $this->assertLevied($this->excise($this->import(new Commodity('2404 11 000 00', 10_000, retailPricePer20: 8))), '188.1¹.ბ', 2125);
    // 10 × 2.40 + 10 × 10 × 30%, as in 2026
    $this->assertLevied($this->excise($this->import(new Commodity('2402 10 000 02', 200, retailPricePer20: 10))), '188.1¹.გ', 54);
});

test('the 2026 rates start on 1 January 2026', function () {
    $cigarettes = new Commodity('2402 20', 10_000, retailPricePer20: 8);

    $this->today = new DateTimeImmutable('2025-12-31');
    $this->assertLevied($this->excise($this->import($cigarettes)), '188.1¹.ა', 2150);

    $this->today = new DateTimeImmutable('2026-01-01');
    $this->assertLevied($this->excise($this->import($cigarettes)), '188.1¹.ა', 2175);
});

test('local quota cigarettes in 2025 pay as other cigarettes', function () {
    $this->today = new DateTimeImmutable('2025-06-01');
    $c = new Commodity('2402 20', 10_000, retailPricePer20: 8, localQuotaCigarettes: true);

    $duty = $this->excise($this->sell(Party::company('factory', Status::ExciseProducer), $c));
    $this->assertLevied($duty, '188.1¹.ა', 2150);
    expect(implode(' ', $duty->notes))->toContain('188.1¹.ა¹');
});

test('in 2024 cigarettes, heated tobacco and cigarillos pay the 188.1 table of then plus 30 percent', function () {
    // Consolidated publication 218 (to Law №4022 of 15.12.2023); restated by Law №4203-XIVმს-Xმპ of 29.05.2024.
    foreach (['2024-01-01', '2024-06-13', '2024-12-31'] as $day) {
        $this->today = new DateTimeImmutable($day);

        // 500 packs × 1.70 + 500 × 8 × 30% = 850 + 1,200
        $this->assertLevied($this->excise($this->import(new Commodity('2402 20', 10_000, retailPricePer20: 8))), '188.1¹.ა', 2050);
        $this->assertLevied($this->excise($this->import(new Commodity('2404 11 000 00', 10_000, retailPricePer20: 8))), '188.1¹.ბ', 2050);
        // 10 × 2.20 + 10 × 10 × 30% = 22 + 30
        $this->assertLevied($this->excise($this->import(new Commodity('2402 10 000 02', 200, retailPricePer20: 10))), '188.1¹.გ', 52);
    }
});

test('the 2025 rates start on 1 January 2025', function () {
    $cigarettes = new Commodity('2402 20', 10_000, retailPricePer20: 8);

    $this->today = new DateTimeImmutable('2024-12-31');
    $this->assertLevied($this->excise($this->import($cigarettes)), '188.1¹.ა', 2050);

    $this->today = new DateTimeImmutable('2025-01-01');
    $this->assertLevied($this->excise($this->import($cigarettes)), '188.1¹.ა', 2150);
});

test('local quota cigarettes in 2024 pay as other cigarettes', function () {
    $this->today = new DateTimeImmutable('2024-06-01');
    $c = new Commodity('2402 20', 10_000, retailPricePer20: 8, localQuotaCigarettes: true);

    $duty = $this->excise($this->sell(Party::company('factory', Status::ExciseProducer), $c));
    $this->assertLevied($duty, '188.1¹.ა', 2050);
    expect(implode(' ', $duty->notes))->toContain('188.1¹.ა¹');
});

test('from 15 July 2020 cigarettes and heated tobacco pay 1.70 per 20 plus 30 percent', function () {
    // Consolidated publications 167 (15/07/2020), 173, 194 and 206; heated tobacco was 2403 99 900 01/02
    // until Law №4022-XIIIმს-Xმპ renumbered it 2404 11 000 00 from 26 January 2024.
    foreach (['2020-07-15', '2023-04-17', '2023-12-31', '2024-01-25'] as $day) {
        $this->today = new DateTimeImmutable($day);

        $this->assertLevied($this->excise($this->import(new Commodity('2402 20', 10_000, retailPricePer20: 8))), '188.1¹.ა', 2050);
        foreach (['2403 99 900 01', '2403 99 900 02'] as $hs) {
            $this->assertLevied($this->excise($this->import(new Commodity($hs, 10_000, retailPricePer20: 8))), '188.1¹.ბ', 2050);
        }
    }
});

test('from Law №4022, 2403 99 900 is tobacco by weight again', function () {
    $this->today = new DateTimeImmutable('2024-01-26');

    // 10 kg × 60
    $this->assertLevied($this->excise($this->import(new Commodity('2403 99 900 02', 10))), '188.1', 600);
});

test('cigarillos paid the 188.1 table alone until Law №2768 added 188.1¹.გ on 18 April 2023', function () {
    $this->today = new DateTimeImmutable('2023-04-17');

    // 10 × 2.20, no retail price needed
    $duty = $this->excise($this->import(new Commodity('2402 10 000 02', 200)));
    $this->assertLevied($duty, '188.1', 22);
    expect(implode(' ', $duty->notes))->toContain('rate alone');

    $this->today = new DateTimeImmutable('2020-07-15');
    $this->assertLevied($this->excise($this->import(new Commodity('2402 10 000 02', 200, retailPricePer20: 10))), '188.1', 22);

    // 10 × 2.20 + 10 × 10 × 30%
    $this->today = new DateTimeImmutable('2023-04-18');
    $this->assertLevied($this->excise($this->import(new Commodity('2402 10 000 02', 200, retailPricePer20: 10))), '188.1¹.გ', 52);
});

test('cigarettes before 15 July 2020 are unresolved, their rates not recorded', function () {
    $this->today = new DateTimeImmutable('2020-07-14');

    foreach (['2402 20', '2402 10 000 02'] as $hs) {
        $duty = $this->excise($this->import(new Commodity($hs, 200, retailPricePer20: 8)));
        expect($duty)->toBeInstanceOf(Unresolved::class)
            ->and($duty->basis()->ref)->toStartWith('188.1¹')
            ->and($duty->reason)->toContain('2020-07-14');
    }

    // Heated tobacco of then falls to the table, which has no 2403 row either.
    $duty = $this->excise($this->import(new Commodity('2403 99 900 01', 200, retailPricePer20: 8)));
    expect($duty)->toBeInstanceOf(Unresolved::class)->and($duty->basis()->ref)->toBe('188.1');

    // 2404 11 000 00 is read from 2024 only.
    $this->today = new DateTimeImmutable('2023-12-31');
    $duty = $this->excise($this->import(new Commodity('2404 11 000 00', 200, retailPricePer20: 8)));
    expect($duty)->toBeInstanceOf(Unresolved::class)->and($duty->basis()->ref)->toStartWith('188.1¹');
});

test('cigarettes need a retail price', function () {
    $this->assertNotTaxable($this->excise($this->import(new Commodity('2402 20', 1000))), '188.1¹.ა');
});

test('cigars per stick from the table', function () {
    $this->assertLevied($this->excise($this->import(new Commodity('2402 10 000 01', 100))), '188.1', 210);
});

test('nicotine liquid per ml', function () {
    $this->assertLevied($this->excise($this->import(new Commodity('2404 12', 500))), '188.1', 600);
});

test('tobacco by weight: 60 GEL per kg until Law №4203 set 30 from 13 June 2024', function () {
    // Publication 218; Law №4203-XIVმს-Xმპ of 29.05.2024, in force on publication (13.06.2024).
    foreach (['2024-01-01' => 600, '2024-06-12' => 600, '2024-06-13' => 300, '2025-01-01' => 300] as $day => $gel) {
        $this->today = new DateTimeImmutable($day);
        foreach (['2401 10', '2403 19'] as $hs) {
            $this->assertLevied($this->excise($this->import(new Commodity($hs, 10))), '188.1', $gel);
        }
    }
});

test('cigars and nicotine liquids before Law №134: 1.9 per stick and 1.0 per ml', function () {
    $this->today = new DateTimeImmutable('2024-12-31');
    $this->assertLevied($this->excise($this->import(new Commodity('2402 10 000 01', 100))), '188.1', 190);
    $this->assertLevied($this->excise($this->import(new Commodity('2404 12', 500))), '188.1', 500);
    $this->assertLevied($this->excise($this->import(new Commodity('2404 19 900 00', 500))), '188.1', 500);

    $this->today = new DateTimeImmutable('2025-01-01');
    $this->assertLevied($this->excise($this->import(new Commodity('2402 10 000 01', 100))), '188.1', 210);
    $this->assertLevied($this->excise($this->import(new Commodity('2404 19 900 00', 500))), '188.1', 600);
});

test('from 15 July 2020: tobacco by weight 60 per kg, cigars 1.9 per stick', function () {
    foreach (['2020-07-15', '2023-12-31'] as $day) {
        $this->today = new DateTimeImmutable($day);
        foreach (['2401 10', '2403 19'] as $hs) {
            $this->assertLevied($this->excise($this->import(new Commodity($hs, 10))), '188.1', 600);
        }
        $this->assertLevied($this->excise($this->import(new Commodity('2402 10 000 01', 100))), '188.1', 190);
    }
});

test('e-cigarette liquids: 0.2 per ml as 3824 90 980 01, 1.0 from Law №2768, renumbered by Law №4022', function () {
    foreach (['2020-07-15' => 100, '2023-04-17' => 100, '2023-04-18' => 500, '2024-01-25' => 500] as $day => $gel) {
        $this->today = new DateTimeImmutable($day);
        $this->assertLevied($this->excise($this->import(new Commodity('3824 90 980 01', 500))), '188.1', $gel);
    }

    // From 26 January 2024 the liquids are 2404 12 and 2404 19 900; the old code has no row.
    $this->today = new DateTimeImmutable('2024-01-26');
    $this->assertLevied($this->excise($this->import(new Commodity('2404 12', 500))), '188.1', 500);
    $duty = $this->excise($this->import(new Commodity('3824 90 980 01', 500)));
    expect($duty)->toBeInstanceOf(Unresolved::class)->and($duty->reason)->toContain('2024-01-26');
});

test('the table\'s tobacco rows before their recorded history are unresolved, not untaxed', function () {
    foreach (['2020-07-14' => ['2401 10', '2403 19', '2402 10 000 01', '2404 12', '3824 90 980 01'], '2024-01-25' => ['2404 12', '2404 19 900 00']] as $day => $codes) {
        $this->today = new DateTimeImmutable($day);
        foreach ($codes as $hs) {
            $duty = $this->excise($this->import(new Commodity($hs, 10)));
            expect($duty)->toBeInstanceOf(Unresolved::class, "$hs on $day")
                ->and($duty->basis()->ref)->toBe('188.1')
                ->and($duty->reason)->toContain($day);
        }
    }

    // Goods outside the table stay outside it.
    $this->today = new DateTimeImmutable('2020-07-14');
    $this->assertNotTaxable($this->excise($this->import(new Commodity('3926 90', 10))), '188');
});

/* ── Alcohol (188¹) ── */

test('beer per litre per degree', function () {
    // 1,000 litres × 5% × 0.12
    $this->assertLevied($this->excise($this->import(new Commodity('2203', 1000, alcoholPercent: 5))), '188¹.1', 600);
});

test('wine carries no excise', function () {
    $this->assertNotTaxable($this->excise($this->import(new Commodity('2204 21', 1000, alcoholPercent: 13))), '188¹.2');
});

test('light fermented drink', function () {
    $this->assertLevied($this->excise($this->import(new Commodity('2206 00 310', 1000, alcoholPercent: 4.5))), '188¹.1', 600);
});

test('stronger fermented drink', function () {
    $this->assertLevied($this->excise($this->import(new Commodity('2206 00 310', 1000, alcoholPercent: 8))), '188¹.1', 5000);
});

test('a 10 to 15 percent drink is fermented or intermediate by how its alcohol was made', function () {
    // 188¹.1 notes ბ.ბ and გ — rows 2 and 4 are both 5 GEL a litre, so the answer is the same either way.
    $this->assertLevied($this->excise($this->import(new Commodity('2206 00 310', 100, alcoholPercent: 12))), '188¹.1', 500);
    $this->assertLevied($this->excise($this->import(new Commodity('2206 00 310', 100, alcoholPercent: 12, fullyFermented: false))), '188¹.1', 500);
    $this->assertSame('Row 4 — intermediate drink', $this->excise($this->import(new Commodity('2206 00 310', 100, alcoholPercent: 18)))->basis()->title);
});

test('ethyl alcohol per litre of pure alcohol', function () {
    // 1,000 litres at 96% = 960 litres of pure alcohol × 7.50
    $this->assertLevied($this->excise($this->import(new Commodity('2207 10', 1000, alcoholPercent: 96))), '188¹.1', 7200);
});

test('brandy at 15', function () {
    $this->assertLevied($this->excise($this->import(new Commodity('2208 20', 100, alcoholPercent: 40))), '188¹.1', 600);
});

test('vodka at 15 and whisky at 2250', function () {
    $this->assertLevied($this->excise($this->import(new Commodity('2208 60', 100, alcoholPercent: 40))), '188¹.1', 600);
    $this->assertLevied($this->excise($this->import(new Commodity('2208 30', 100, alcoholPercent: 40))), '188¹.1', 900);
});

/* ── Fuels and gases (188.1, 182.1.დ) ── */

test('diesel by the tonne', function () {
    $this->assertLevied($this->excise($this->import(new Commodity('2710 19 43', 10))), '188.1', 4000);
});

test('bilge water at 100', function () {
    $this->assertLevied($this->excise($this->import(new Commodity('2710 99 000 00', 10))), '188.1', 1000);
});

test('gas sold for vehicles is taxed on supply', function () {
    $sale = $this->sell($this->shop, new Commodity('2711 21', 5));

    $this->assertLevied($this->excise($sale), '188.1', 1000);
});

/* ── Call termination (188.3) ── */

test('mobile call termination', function () {
    $this->assertLevied($this->excise($this->sell(Party::company('telco'), new Commodity(Calls::MOBILE, 10_000))), '188.3', 1500);
    $this->assertLevied($this->excise($this->sell(Party::company('telco'), new Commodity(Calls::FIXED, 10_000))), '188.3', 800);
});

/* ── Credit for excise raw materials (189) ── */

test('producer credits the excise on raw materials bought from their producer', function () {
    $duty = $this->excise($this->whiskyFrom(new ExciseInput(Money::GEL(60), ExciseEvidence::TaxInvoice, description: 'ethyl alcohol')));

    $this->assertLevied($duty, '189.1', 30);
    $this->assertSame(4.0, $duty->quantity);
    $this->assertSame('2026-11-15', $duty->due->format('Y-m-d'));
    expect($duty->notes)->toContain('Excise on the goods supplied: 90.00 GEL (188¹.1).')
        ->toContain('Excise of 60.00 GEL on ethyl alcohol, by tax invoice (189.3): credit 60.00 GEL.')
        ->toContain('Less the credit for excise raw materials: 60.00 GEL (189.1).');
});

test('raw materials the producer imported are credited too', function () {
    $duty = $this->excise($this->whiskyFrom(
        new ExciseInput(Money::GEL(20), ExciseEvidence::CustomsDeclaration),
        new ExciseInput(Money::GEL(25), ExciseEvidence::TaxInvoice),
    ));

    $this->assertLevied($duty, '189.1', 45);
});

test('the credit is at most the excise on the goods supplied', function () {
    $duty = $this->excise($this->whiskyFrom(
        new ExciseInput(Money::GEL(50), ExciseEvidence::CustomsDeclaration),
        new ExciseInput(Money::GEL(60), ExciseEvidence::TaxInvoice),
    ));

    $this->assertLevied($duty, '189.1', 0);
    expect($duty->notes)->toContain('Credit 110.00 GEL capped at the excise on the goods supplied, 90.00 GEL (189.1); the rest is not credited on this supply.');
});

test('without a document proving the excise was paid there is no credit', function () {
    $duty = $this->excise($this->whiskyFrom(
        new ExciseInput(Money::GEL(60), null, description: 'spirit'),
        new ExciseInput(Money::GEL(10), ExciseEvidence::TaxInvoice),
    ));
    $this->assertLevied($duty, '189.1', 80);
    expect($duty->notes)->toContain('No credit for the excise of 60.00 GEL on spirit: no tax invoice or customs declaration proves it was paid (189.3).');

    $none = $this->excise($this->whiskyFrom(new ExciseInput(Money::GEL(60), null)));
    $this->assertLevied($none, '188¹.1', 90);
    expect($none->notes)->toHaveCount(1);
});

test('excise charged on a 190¹ sale is credited by the excise declaration', function () {
    $this->assertLevied($this->excise($this->whiskyFrom(new ExciseInput(Money::GEL(30), ExciseEvidence::ExciseDeclaration))), '189.1', 60);
});

test('raw materials that also made non-excise goods are credited in proportion', function () {
    $duty = $this->excise($this->whiskyFrom(new ExciseInput(Money::GEL(80), ExciseEvidence::TaxInvoice, exciseShare: 0.25)));

    $this->assertLevied($duty, '189.1', 70);
    expect($duty->notes)->toContain('Excise of 80.00 GEL on raw materials, by tax invoice (189.3), 25% of it for the excise goods made from them (189.4): credit 20.00 GEL.');
});

test('the share of excise goods is between 0 and 1', function () {
    new ExciseInput(Money::GEL(80), ExciseEvidence::TaxInvoice, exciseShare: 1.5);
})->throws(InvalidArgumentException::class);

test('raw materials change nothing for an exempt supply or a reseller', function () {
    $input = new ExciseInput(Money::GEL(60), ExciseEvidence::TaxInvoice);
    $export = new Pay(Party::foreignCompany('buyer', 'DE'), $this->producer, K::GoodsSupply, Money::GEL(5000), $this->today,
        Place::exportTo('DE'), commodity: new Commodity('2208 20', 100, alcoholPercent: 40), exciseInputs: [$input]);
    $resale = new Pay(Party::person('customer'), $this->shop, K::GoodsSupply, Money::GEL(1000), $this->today,
        commodity: new Commodity('2208 30', 10, alcoholPercent: 40), exciseInputs: [$input]);

    $this->assertInstanceOf(ExemptWithCredit::class, $this->excise($export));
    $this->assertSame('194.6.ა', $this->excise($export)->basis()->ref);
    $this->assertNotTaxable($this->excise($resale), '182–184');
});

test('a refund reverses the excise left after the credit', function () {
    $sale = $this->whiskyFrom(new ExciseInput(Money::GEL(60), ExciseEvidence::TaxInvoice));

    $this->assertSame(-3000, $this->excise(new Refund($sale, $this->today))->amount->minor);
});

/* ── Credit for goods acquired for maturing (189.5) ── */

test('excise on spirit imported for maturing is credited in full', function () {
    $spirit = new Commodity('2208 20', 1000, alcoholPercent: 70);
    $credit = $this->excise(new AcquireForMaturing($this->producer, $spirit, Money::GEL(15_750), $this->today, imported: true,
        description: 'grape spirit'));

    $this->assertLevied($credit, '189.5', -15_750);
    $this->assertSame('distillery', $credit->taxpayer->id);
    $this->assertSame(Collection::MonthlyDeclaration, $credit->collection);
    $this->assertSame('2026-11-15', $credit->due->format('Y-m-d'));
    expect($credit->notes)->toBe(['Excise of 15750.00 GEL paid or payable on grape spirit (HS 2208 20), imported for maturing: credited in full, without the 189.1 cap (189.5).']);
});

test('excise on goods bought for maturing is credited, with no 189.3 document', function () {
    $wine = new Commodity('2204 21', 500, alcoholPercent: 13);
    $credit = $this->excise(new AcquireForMaturing($this->shop, $wine, Money::GEL(300), $this->today));

    $this->assertLevied($credit, '189.5', -300);
    expect($credit->notes[0])->toContain('bought for maturing');
});

test('the import itself still pays excise at customs', function () {
    $spirit = new Commodity('2208 30', 10, alcoholPercent: 40);

    $this->assertLevied($this->excise($this->import($spirit)), '188¹.1', 90);
});

test('goods that are not excise goods earn no maturing credit', function () {
    $coffee = new AcquireForMaturing($this->shop, new Commodity('0901 21', 100), Money::GEL(50), $this->today);

    $this->assertNotTaxable($this->excise($coffee), '188');
});

test('a refund of the purchase reverses the maturing credit', function () {
    $bought = new AcquireForMaturing($this->shop, new Commodity('2208 20', 100, alcoholPercent: 70), Money::GEL(1000), $this->today);

    $this->assertSame(100_000, $this->excise(new Refund($bought, $this->today))->amount->minor);
});

test('no other tax is charged on an acquisition for maturing', function () {
    $acquired = new AcquireForMaturing($this->producer, new Commodity('2208 20', 1000, alcoholPercent: 70), Money::GEL(15_750), $this->today, imported: true);
    $report = $this->taxEngine()->process($acquired);

    expect($report->outcomes->keys()->all())->toContain('vat', 'income', 'profit', 'import', 'property');
    foreach ($report->outcomes as $tax => $outcome) {
        if ($tax !== 'excise') {
            expect($outcome)->toBeInstanceOf(NotTaxable::class);
        }
    }
    $this->assertLevied($report->for('excise'), '189.5', -15_750);
});

test('the excise on goods acquired for maturing cannot be negative', function () {
    new AcquireForMaturing($this->shop, new Commodity('2208 20', 100), Money::GEL(-1), $this->today);
})->throws(InvalidArgumentException::class);

/* ── Refund on a car or motorcycle exported within 180 days (189.8) ── */

test('a car exported within 180 days of release gets its excise back', function () {
    $refund = $this->excise(new ReexportVehicle($this->car(engineCc: 2000, yearMade: 2019), new DateTimeImmutable('2027-01-15')));

    $this->assertLevied($refund, '189.8', -9000);   // 188.13: 2,000 cm³ × 4.50 paid on the release
    $this->assertSame('importer', $refund->taxpayer->id);
    $this->assertSame(Collection::AtCustoms, $refund->collection);
    $this->assertSame('2027-01-15', $refund->due->format('Y-m-d'));
    expect($refund->notes[0])->toBe('9000.00 GEL paid on the release on 2026-10-30 (188.13): 100% of it refunded (189.8).')
        ->and($refund->notes[1])->toContain('last day 2027-04-28');
});

test('a motorcycle gets its excise back too', function () {
    $bike = $this->import(new Commodity('8711 20', engineCc: 250, yearMade: 2023));

    $this->assertLevied($this->excise(new ReexportVehicle($bike, new DateTimeImmutable('2026-12-01'))), '189.8', -175);
});

test('a side-car gets no refund on export', function () {
    $sideCar = $this->import(new Commodity('8711 90', sideCar: true));
    $outcome = $this->excise(new ReexportVehicle($sideCar, new DateTimeImmutable('2026-12-01')));

    $this->assertNotTaxable($outcome, '189.8');
    expect($outcome->reason)->toContain('side-car');
});

test('the 180 days count from the day after the release', function () {
    $car = $this->car(engineCc: 2000, yearMade: 2022);

    $this->assertLevied($this->excise(new ReexportVehicle($car, new DateTimeImmutable('2027-04-28'))), '189.8', -3000);
    $this->assertNotTaxable($this->excise(new ReexportVehicle($car, new DateTimeImmutable('2027-04-29'))), '189.8');
});

test('a vehicle still in Georgia gets no refund', function () {
    $outcome = $this->excise(new ReexportVehicle($this->car(engineCc: 2000, yearMade: 2022), new DateTimeImmutable('2026-12-01'), leftGeorgia: false));

    $this->assertNotTaxable($outcome, '189.8');
    expect($outcome->reason)->toContain('has not left Georgia');
});

test('the refund is of the excise on the release, at the car age then', function () {
    // Made in 2020: 6 years old on release in 2026 (188.12), 7 by the export in 2027 (188.13)
    $car = new Import($this->importer, Money::GEL(10_000), new DateTimeImmutable('2026-12-20'),
        commodity: new Commodity('8703 23', 1, engineCc: 2000, yearMade: 2020));

    $this->assertLevied($this->excise(new ReexportVehicle($car, new DateTimeImmutable('2027-01-10'))), '189.8', -3000);
});

test('the excise the importer says it paid is refunded instead', function () {
    $exported = new ReexportVehicle($this->car(engineCc: 2000, yearMade: 2019), new DateTimeImmutable('2027-01-15'), excisePaid: Money::GEL(8500));

    $this->assertLevied($this->excise($exported), '189.8', -8500);
});

test('a car that paid no excise on release gets nothing back', function () {
    $electric = $this->import(new Commodity('8703 80', electric: true));
    $outcome = $this->excise(new ReexportVehicle($electric, new DateTimeImmutable('2026-12-01')));

    $this->assertNotTaxable($outcome, '189.8');
    expect($outcome->reason)->toContain('194.5.ლ');
});

test('only cars and motorcycles get their excise back on export', function () {
    $whisky = $this->import(new Commodity('2208 30', 10, alcoholPercent: 40));

    $this->assertNotTaxable($this->excise(new ReexportVehicle($whisky, new DateTimeImmutable('2026-12-01'))), '189.8');
    expect($this->excise(new ReexportVehicle(new Import($this->importer, Money::GEL(1), $this->today), new DateTimeImmutable('2026-12-01'))))
        ->toBeInstanceOf(Unresolved::class);
});

test('a vehicle cannot be exported before its release', function () {
    new ReexportVehicle($this->car(engineCc: 2000, yearMade: 2022), new DateTimeImmutable('2026-10-29'));
})->throws(InvalidArgumentException::class);

/* ── Refund and the law ── */

test('refund reverses the duty', function () {
    $sale = $this->sell($this->producer, new Commodity('2208 30', 10, alcoholPercent: 40));
    $duty = $this->excise(new Refund($sale, $this->today));

    $this->assertSame(-9000, $duty->amount->minor);
});

test('every rate rule cites an article', function () {
    $root = dirname(__DIR__, 2) . '/src/Excise/Rate';
    $checked = 0;

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root)) as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }

        $reflection = new ReflectionClass('GeorgianTax\\Excise\\Rate\\' . $file->getBasename('.php'));

        if ($reflection->isInterface()) {
            continue;
        }

        $this->assertNotEmpty($reflection->getAttributes(Article::class), "{$reflection->name} has no #[Article].");
        $checked++;
    }

    $this->assertSame(6, $checked);
});
