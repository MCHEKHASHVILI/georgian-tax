<?php

declare(strict_types=1);

use GeorgianTax\Domain\Asset\Asset;
use GeorgianTax\Domain\Asset\AssetType;
use GeorgianTax\Domain\Event\Collateral;
use GeorgianTax\Domain\Event\ForcedSale;
use GeorgianTax\Domain\Event\ForcedSaleKind;
use GeorgianTax\Domain\Event\Import;
use GeorgianTax\Domain\Event\OwnProperty;
use GeorgianTax\Domain\Event\Pay;
use GeorgianTax\Domain\Event\Sell;
use GeorgianTax\Domain\Event\TaxFreeExport;
use GeorgianTax\Domain\Event\TemporaryAdmission;
use GeorgianTax\Domain\Event\WarehousePurchase;
use GeorgianTax\Domain\Event\WarehouseSource;
use GeorgianTax\Domain\Goods\Commodity;
use GeorgianTax\Domain\Income\IncomeKind;
use GeorgianTax\Domain\Income\Place;
use GeorgianTax\Domain\Party\Party;
use GeorgianTax\Domain\Party\PartyKind;
use GeorgianTax\Domain\Party\Residency;
use GeorgianTax\Domain\Party\Status;
use GeorgianTax\Domain\Property\PropertyItem;
use GeorgianTax\Domain\Property\PropertyKind;
use GeorgianTax\Facades\GeorgianTax;
use GeorgianTax\GeorgianTaxServiceProvider;
use Mchekhashvili\Money\Money;
use Mchekhashvili\TaxLegislation\Facades\Taxes;

/*
| The examples in README.md, run as written, so the README does not drift from the code.
| A failure here means the README needs the same change as the code.
*/

it('pays a foreign service fee as the README says', function () {
    $report = GeorgianTax::process(new Pay(
        payer:  Party::company('acme'),
        payee:  Party::foreignCompany('gmbh', 'DE'),
        for:    IncomeKind::ServiceFee,
        amount: Money::GEL(1000),
        on:     new DateTimeImmutable('2026-10-30'),
        place:  Place::abroad('DE'),
    ));

    expect((string) $report->for('income'))->toBe("Art. 134.1.ე — Other Georgian-source income of a non-resident: 10% of 1000.00 GEL = 100.00 GEL, withheld by acme, due 2026-11-15")
        ->and((string) $report->for('vat'))->toBe('Art. 161.1.ა — Reverse charge: 18% of 1000.00 GEL = 180.00 GEL, reverse-charged by acme, due 2026-11-15')
        ->and((string) $report->netToRecipient())->toBe('900.00 GEL')
        ->and($report->outcomes->keys()->all())->toBe(['import', 'excise', 'vat', 'income', 'profit', 'property']);
});

it('imports a car through three taxes as the README says', function () {
    $report = GeorgianTax::process(new Import(
        importer:     Party::company('autos', Status::VatPayer),
        customsValue: Money::GEL(20_000),
        on:           new DateTimeImmutable('2026-10-30'),
        commodity:    new Commodity('8703 23', engineCc: 2000, yearMade: 2019),
    ));

    expect((string) $report->for('import'))->toStartWith('Art. 197.6 — Passenger car import tax: 2000 cm³ × 0.05 GEL = 135.00 GEL')
        ->and((string) $report->for('excise'))->toStartWith('Art. 188.13 — Passenger car: 2000 cm³ × 4.50 GEL = 9000.00 GEL')
        ->and((string) $report->for('vat'))->toStartWith('Art. 165².2.ა — VAT on import: 18% of 29135.00 GEL = 5244.30 GEL');
});

it('admits the car temporarily as the README says', function () {
    $report = GeorgianTax::process(new TemporaryAdmission(
        goods: new Import(Party::company('autos', Status::VatPayer), Money::GEL(20_000), new DateTimeImmutable('2026-10-30'),
            commodity: new Commodity('8703 23', engineCc: 2000, yearMade: 2019)),
        until: new DateTimeImmutable('2026-12-15'),
    ));

    expect((string) $report->for('import'))->toBe('Art. 197.4 — Import tax on temporary admission: 3 month × 4.05 GEL = 12.15 GEL, paid by autos, due 2026-11-15')
        ->and($report->for('vat')->basis()->ref)->toBe('160²')
        ->and($report->for('excise')->basis()->ref)->toBe('183.ბ');
});

it('taxes company property as the README says', function () {
    $report = GeorgianTax::process(new OwnProperty(Party::company('acme'), new PropertyItem(PropertyKind::Building, Money::GEL(100_000), acquiredYear: 1998), 2026));

    expect((string) $report->for('property'))->toStartWith('Art. 202.1 — Company property: 1% of 300000.00 GEL = 3000.00 GEL, paid by acme, due 2027-04-01');
});

it('gives Georgia\'s engine the ways the README names', function () {
    expect(app(GeorgianTaxServiceProvider::ENGINE)->taxes()->keys()->all())
        ->toBe(GeorgianTax::taxes()->keys()->all())
        ->and(Taxes::forCountry('GE')->taxes()->keys()->all())->toBe(GeorgianTax::taxes()->keys()->all());
});

it('taxes a forced sale as the README says', function () {
    $debtor = Party::company('debtor');
    $bailiff = Party::person('bailiff', Status::PrivateBailiff);
    $equipment = new Asset(AssetType::Other, new DateTimeImmutable('2022-03-01'), Money::GEL(20_000));
    $today = new DateTimeImmutable('2026-10-30');

    $report = GeorgianTax::process(new Sell($debtor, Party::company('buyer', Status::VatPayer), $equipment, Money::GEL(11_800), $today,
        forcedSale: new ForcedSale(ForcedSaleKind::Enforcement, by: $bailiff)));

    expect((string) $report->for('vat'))->toBe('Art. 161¹.1 — VAT in particular cases: 18% of 10000.00 GEL = 1800.00 GEL, withheld by bailiff, due 2026-11-15')
        ->and($report->for('vat')->creditableBy->id)->toBe('buyer');
});

it('reverse-charges collateral as the README says', function () {
    $equipment = new Asset(AssetType::Other, new DateTimeImmutable('2022-03-01'), Money::GEL(20_000));
    $today = new DateTimeImmutable('2026-10-30');

    $report = GeorgianTax::process(new Sell(Party::company('debtor'), Party::company('lender'), $equipment, Money::GEL(8_000), $today,
        collateral: new Collateral(marketPrice: Money::GEL(10_000))));

    expect((string) $report->for('vat'))->toBe('Art. 161.1.ბ — Reverse charge: 18% of 10000.00 GEL = 1800.00 GEL, reverse-charged by lender, due 2026-11-15');
});

it('reverse-charges goods bought in a customs warehouse as the README says', function () {
    $goods = new Asset(AssetType::Other, new DateTimeImmutable('2026-09-01'), Money::GEL(9_000));
    $today = new DateTimeImmutable('2026-10-30');
    $importer = Party::company('importer', Status::VatPayer);
    $release = new Import($importer, customsValue: Money::GEL(10_000), on: $today, dutiesAndFees: Money::GEL(500));

    $report = GeorgianTax::process(new Sell(Party::company('trader'), $importer, $goods, Money::GEL(12_000), $today,
        warehousePurchase: new WarehousePurchase(WarehouseSource::CustomsWarehouse, $release)));

    expect((string) $report->for('vat'))->toBe('Art. 161.1.გ — Reverse charge: 18% of 1500.00 GEL = 270.00 GEL, reverse-charged by importer, due 2026-11-15')
        ->and((string) GeorgianTax::process($release)->for('vat'))->toContain('18% of 10500.00 GEL = 1890.00 GEL');
});

it('refunds a foreign shopper\'s VAT as the README says', function () {
    $goods = new Asset(AssetType::Other, new DateTimeImmutable('2026-09-01'), Money::GEL(600));
    $today = new DateTimeImmutable('2026-10-30');
    $shop = Party::company('shop', Status::VatPayer);
    $tourist = new Party('anna', PartyKind::Individual, Residency::NonResident, country: 'DE', citizenship: 'DE');

    $report = GeorgianTax::process(new TaxFreeExport(
        purchase:   new Sell($shop, $tourist, $goods, Money::GEL(1_000), $today),
        exportedOn: new DateTimeImmutable('2026-12-20'),
    ));

    expect((string) $report->for('vat'))->toBe('Art. 181.5 — VAT refund to a foreign citizen on goods taken out of Georgia: 1 receipt × -180.00 GEL = -180.00 GEL, paid by anna, due 2026-12-20');
});
