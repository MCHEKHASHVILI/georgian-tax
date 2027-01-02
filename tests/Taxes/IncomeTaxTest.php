<?php

declare(strict_types=1);

use GeorgianTax\Domain\Asset\Asset;
use GeorgianTax\Domain\Asset\AssetType;
use GeorgianTax\Domain\Event\CloseGamblingMonth;
use GeorgianTax\Domain\Event\GamblingActivity as G;
use GeorgianTax\Domain\Event\Gift;
use GeorgianTax\Domain\Event\Inherit;
use GeorgianTax\Domain\Event\Pay;
use GeorgianTax\Domain\Event\Refund;
use GeorgianTax\Domain\Event\Sell;
use GeorgianTax\Domain\Income\HeirOrder;
use GeorgianTax\Domain\Income\IncomeKind as K;
use GeorgianTax\Domain\Income\Place;
use GeorgianTax\Domain\Party\Party;
use GeorgianTax\Domain\Party\PartyKind;
use GeorgianTax\Domain\Party\Regime;
use GeorgianTax\Domain\Party\Relief;
use GeorgianTax\Domain\Party\Residency;
use GeorgianTax\Domain\Party\Status;
use Mchekhashvili\TaxLegislation\Engine\Outcome\Collection;
use Mchekhashvili\TaxLegislation\Engine\Outcome\NotTaxable;
use Mchekhashvili\TaxLegislation\Engine\Outcome\Taxable;
use Mchekhashvili\TaxLegislation\Engine\Outcome\Unresolved;
use GeorgianTax\IncomeTax\IncomeTax;
use Mchekhashvili\TaxLegislation\Law\Article;
use GeorgianTax\Tests\Support\IncomeTaxCase;
use Mchekhashvili\Money\Money;
use Mchekhashvili\TaxLegislation\Engine\Outcome\Exempt;

/** One test per row of docs/CATALOGUE.md. */
uses(IncomeTaxCase::class);

/* ── Salary ── */

test('salary is withheld at twenty percent', function () {
    $report = $this->process($this->pay($this->company, $this->person, K::Salary, 3000));

    $this->assertTaxed($report->for('income'), '154.1.ა', '20%', Collection::WithheldAtSource, 'acme', 600);
    $this->assertSame(240000, $report->netToRecipient()->minor);
});

test('salary from an employer in bankruptcy is exempt, but not from an electricity distributor (309.57)', function () {
    $this->assertExempt($this->income($this->pay(Party::company('bust', Status::Bankrupt), $this->person, K::Salary, 1000)), '82.1.ჰ¹');
    $this->assertTaxed($this->income($this->pay(Party::company('grid', Status::Bankrupt, Status::ElectricityDistributor), $this->person, K::Salary, 1000)), '154.1.ა', '20%', Collection::WithheldAtSource, 'grid', 200);
});

test('income of a person in bankruptcy is exempt, but not an electricity distributors (309.57)', function () {
    $bust = Party::person('bust', Status::Bankrupt)->withKind(PartyKind::IndividualEntrepreneur);
    $grid = Party::person('grid', Status::Bankrupt, Status::ElectricityDistributor)->withKind(PartyKind::IndividualEntrepreneur);

    $this->assertExempt($this->income($this->pay($this->company, $bust, K::ServiceFee, 1000)), '82.1.ჰ');
    $this->assertTaxed($this->income($this->pay($this->company, $grid, K::ServiceFee, 1000)), '80.1', '20%', Collection::AnnualDeclaration, null, 200);
});

test('international company salary is five percent', function () {
    $employer = Party::company('intl', Status::InternationalCompany);

    $this->assertTaxed($this->income($this->pay($employer, $this->person, K::Salary, 1000)), '23.7', '5%', Collection::WithheldAtSource);
});

test('free zone salary is left to the government resolution', function () {
    $outcome = $this->income($this->pay(Party::company('fiz', Status::FreeIndustrialZone), $this->person, K::Salary, 1000));

    $this->assertInstanceOf(Unresolved::class, $outcome);
    $this->assertSame('153.9', $outcome->basis()->ref);
});

test('non resident employee is withheld under article 134', function () {
    $outcome = $this->income($this->pay($this->company, Party::foreigner('john', 'US'), K::Salary, 1000));

    $this->assertTaxed($outcome, '134.1.ვ', '20%', Collection::WithheldAtSource, 'acme');
});

test('short stay for foreign employer is exempt', function () {
    $event = new Pay(Party::foreignCompany('gmbh', 'DE'), Party::foreigner('hans', 'DE'), K::Salary, Money::GEL(5000), $this->today, daysWorkedInGeorgia: 20);

    $this->assertExempt($this->income($event), '82.1.შ');
});

test('foreign employer without pe leaves the employee to pay', function () {
    $outcome = $this->income($this->pay(Party::foreignCompany('gmbh', 'DE'), $this->person, K::Salary, 1000));

    $this->assertTaxed($outcome, '154.1.ა', '20%', Collection::MonthlyDeclaration);
});

test('small business first six thousand of salaries is not taxed', function () {
    $employer = Party::person('shop')->withKind(PartyKind::IndividualEntrepreneur)->with(Regime::SmallBusiness);

    $this->assertExempt($this->income($this->pay($employer, $this->person, K::Salary, 1500)), '94.4');
});

/* ── Services and rent ── */

test('service from an individual is withheld', function () {
    $this->assertTaxed($this->income($this->pay($this->company, $this->person, K::ServiceFee, 1000)), '154.1.დ', '20%', Collection::WithheldAtSource, 'acme');
});

test('vat registered individual declares service income', function () {
    $this->assertTaxed($this->income($this->pay($this->company, Party::person('vat', Status::VatPayer), K::ServiceFee, 1000)), '154.1.დ', '20%', Collection::AnnualDeclaration);
});

test('micro business pays no income tax', function () {
    $this->assertExempt($this->income($this->pay($this->company, $this->person->with(Regime::MicroBusiness), K::ServiceFee, 1000)), '86');
});

test('small business pays one percent', function () {
    $small = $this->person->withKind(PartyKind::IndividualEntrepreneur)->with(Regime::SmallBusiness);

    $this->assertTaxed($this->income($this->pay($this->company, $small, K::ServiceFee, 1000)), '90.1', '1%', Collection::MonthlyDeclaration, null, 10);
});

test('small business pays three percent above the threshold', function () {
    $small = $this->person->withKind(PartyKind::IndividualEntrepreneur)->with(Regime::SmallBusiness);
    $this->ledger->seed($small, null, K::ServiceFee, 2026, Money::GEL(499_000));

    $this->assertTaxed($this->income($this->pay($this->company, $small, K::ServiceFee, 5000)), '90.2', '3%', Collection::MonthlyDeclaration);
});

test('residential rent without deductions is five percent', function () {
    $event = new Pay($this->company, $this->person, K::ResidentialRent, Money::GEL(1000), $this->today, noDeductionsOnResidentialRent: true);

    $this->assertTaxed($this->income($event), '154.1.დ', '5%', Collection::WithheldAtSource);
});

test('rent from a private tenant is declared', function () {
    $this->assertTaxed($this->income($this->pay(Party::person('tenant'), $this->person, K::Rent, 800)), '154.1.დ', '20%', Collection::AnnualDeclaration);
});

/* ── Dividends and interest ── */

test('dividend is five percent', function () {
    $this->assertTaxed($this->income($this->pay($this->company, $this->person, K::Dividend, 1000)), '130.1', '5%', Collection::WithheldAtSource);
});

test('a virtual asset trading platforms or its brokers dividend is exempt from 1 February 2027 (23².2)', function () {
    foreach ([Status::VirtualAssetPlatform, Status::VirtualAssetBroker] as $status) {
        $pay = fn (string $day) => $this->income(new Pay(Party::company('vasp', $status), $this->person, K::Dividend, Money::GEL(1000), new DateTimeImmutable($day)));

        $this->assertExempt($pay('2027-02-01'), '23².2');
        $this->assertTaxed($pay('2027-01-31'), '130.1', '5%', Collection::WithheldAtSource);
    }
});

test('a virtual asset platforms dividend out of profit before its status is withheld (309.148)', function () {
    foreach ([Status::VirtualAssetPlatform, Status::VirtualAssetBroker] as $status) {
        $vasp = new Party('vasp', PartyKind::Company, statuses: [$status], statusSince: [$status->name => new DateTimeImmutable('2027-05-10')]);
        $pay = fn (?int $year, ?int $month = null) => $this->income(new Pay($vasp, $this->person, K::Dividend, Money::GEL(1000), new DateTimeImmutable('2027-09-01'), profitYear: $year, profitMonth: $month));

        $before = $pay(2027, 4);
        $this->assertTaxed($before, '130.1', '5%', Collection::WithheldAtSource, taxGel: 50);
        expect($before->notes)->toContain('Out of the net profit of April 2027, before the status was granted: 23².2 does not reach it (309.148), so it is taxed by the general rules.');
        $this->assertTaxed($pay(2026), '130.1', '5%', Collection::WithheldAtSource);

        $this->assertExempt($pay(2027, 6), '23².2');
        $this->assertExempt($pay(null), '23².2');

        $unsettled = $pay(2027, 5);
        expect($unsettled)->toBeInstanceOf(Unresolved::class)
            ->and($unsettled->basis()->ref)->toBe('309.148');
    }

    // A non-resident partner: 134.1.ა sends it to 130.1 as well.
    $vasp = new Party('vasp', PartyKind::Company, statuses: [Status::VirtualAssetPlatform], statusSince: ['VirtualAssetPlatform' => new DateTimeImmutable('2027-05-10')]);
    $abroad = $this->income(new Pay($vasp, Party::foreignCompany('holdco', 'NL'), K::Dividend, Money::GEL(1000), new DateTimeImmutable('2027-09-01'), profitYear: 2027, profitMonth: 1));
    $this->assertTaxed($abroad, '130.1', '5%', Collection::WithheldAtSource, taxGel: 50);
});

test('bank dividend from recent profits is exempt', function () {
    $event = new Pay(Party::company('bank', Status::CreditInstitution), $this->person, K::Dividend, Money::GEL(1000), $this->today, profitYear: 2024);

    $this->assertExempt($this->income($event), '130.8');
});

test('a gaming halls or online gamblings dividend from that parts 2025 profit is exempt', function () {
    $hall = Party::company('hall', Status::GamblingOrganizer);
    $fromHall = new Pay($hall, $this->person, K::Dividend, Money::GEL(1000), $this->today, profitYear: 2025, gamblingPart: G::GamingHall);
    $fromOnline = new Pay($hall, $this->person, K::Dividend, Money::GEL(1000), $this->today, profitYear: 2026, gamblingPart: G::OnlineGambling);

    $this->assertExempt($this->income($fromHall), '130.9');
    $this->assertExempt($this->income($fromOnline), '130.9');
    expect($this->income($fromHall)->reason)->toContain('a gaming hall')->toContain('98.6')
        ->and($this->income($fromOnline)->reason)->toContain('online gambling');
});

test('130.9 does not reach an online totalizators dividend, nor a gambling organizers other profit, nor 2024 profit', function () {
    $organizer = Party::company('organizer', Status::GamblingOrganizer);
    $dividend = fn (?G $part, int $year) => $this->income(new Pay($organizer, $this->person, K::Dividend, Money::GEL(1000), $this->today, profitYear: $year, gamblingPart: $part));

    $this->assertTaxed($dividend(G::OnlineTotalizator, 2026), '130.1', '5%', Collection::WithheldAtSource); // 309.16, not 98.6
    $this->assertTaxed($dividend(null, 2026), '130.1', '5%', Collection::WithheldAtSource);                   // the company's other business
    $this->assertTaxed($dividend(G::GamingHall, 2024), '130.1', '5%', Collection::WithheldAtSource);
});

test('the gambling part alone does not exempt a company not a gambling organizer', function () {
    $event = new Pay($this->company, $this->person, K::Dividend, Money::GEL(1000), $this->today, profitYear: 2026, gamblingPart: G::GamingHall);

    $this->assertTaxed($this->income($event), '130.1', '5%', Collection::WithheldAtSource);
});

test('deposit interest from a bank is exempt', function () {
    $this->assertExempt($this->income($this->pay(Party::company('bank', Status::LicensedFinancialInstitution), $this->person, K::Interest, 100)), '131.5');
});

test('interest from a company is five percent', function () {
    $this->assertTaxed($this->income($this->pay($this->company, $this->person, K::Interest, 100)), '131.1', '5%', Collection::WithheldAtSource);
});

/* ── Non-residents ── */

test('foreign company serving a georgian company from abroad is withheld ten percent', function () {
    $event = new Pay($this->company, Party::foreignCompany('gmbh', 'DE'), K::ServiceFee, Money::GEL(1000), $this->today, Place::abroad('DE'));

    $this->assertTaxed($this->income($event), '134.1.ე', '10%', Collection::WithheldAtSource, 'acme', 100);
});

test('rent paid to a foreign company by a non agent is left to its profit tax year', function () {
    $outcome = $this->income($this->pay(Party::person('tenant'), Party::foreignCompany('gmbh', 'DE'), K::Rent, 1000));

    $this->assertNotTaxable($outcome, '97.11'); // 97.4: not 134.1.ე
    $this->assertTaxed($this->income($this->pay($this->company, Party::foreignCompany('gmbh', 'DE'), K::Rent, 1000)), '134.1.ე', '10%', Collection::WithheldAtSource, 'acme', 100);
});

test('foreign pe abroad takes the service out of georgian source', function () {
    $event = new Pay($this->company, Party::foreignCompany('gmbh', 'DE'), K::ServiceFee, Money::GEL(1000), $this->today, Place::abroad('DE', providerProvedForeignPE: true));

    $this->assertNotTaxable($this->income($event), '79.ბ');
});

test('preferential tax country is fifteen percent', function () {
    $offshore = Party::foreignCompany('ltd', 'VG', Status::PreferentialTaxJurisdiction);
    $event = new Pay($this->company, $offshore, K::ServiceFee, Money::GEL(1000), $this->today, Place::abroad('VG'));

    $this->assertTaxed($this->income($event), '134.1.ე', '15%', Collection::WithheldAtSource);
});

test('non resident royalty is five percent', function () {
    $this->assertTaxed($this->income($this->pay($this->company, Party::foreignCompany('ip', 'NL'), K::Royalty, 1000)), '134.1.ბ¹', '5%', Collection::WithheldAtSource);
});

test('international transport is ten percent', function () {
    $this->assertTaxed($this->income($this->pay($this->company, Party::foreignCompany('ship', 'TR'), K::InternationalTransport, 1000)), '134.1.გ', '10%', Collection::WithheldAtSource);
});

test('non resident with a georgian pe is not withheld', function () {
    $withPe = new Party('branch', PartyKind::Company, Residency::NonResident, 'DE', hasGeorgianPE: true);

    $this->assertNotTaxable($this->income($this->pay($this->company, $withPe, K::ServiceFee, 1000)), '134.1');
});

test('non resident selling a georgian flat declares the gain', function () {
    $flat = new Asset(AssetType::Dwelling, new DateTimeImmutable('2025-06-01'), Money::GEL(100_000));
    $sale = new Sell(Party::foreigner('john', 'US'), $this->person, $flat, Money::GEL(120_000), $this->today);

    $this->assertTaxed($this->income($sale), '80.4', '5%', Collection::AnnualDeclaration, null, 1000);
});

/* ── Scope ── */

test('resident company pays profit tax not income tax', function () {
    $this->assertNotTaxable($this->income($this->pay($this->company, Party::company('client'), K::ServiceFee, 1000)), '96');
});

test('residents foreign source income is exempt', function () {
    $event = new Pay(Party::foreignCompany('gmbh', 'DE'), $this->person, K::ServiceFee, Money::GEL(1000), $this->today, Place::abroad('DE'));

    $this->assertExempt($this->income($event), '82.1.ფ');
});

/* ── Selling assets ── */

test('flat held over two years is exempt', function () {
    $this->assertExempt($this->income($this->sell(AssetType::Dwelling, '2023-01-01', 100_000, 150_000)), '82.1.ვ.ა');
});

test('flat held under two years is five percent of the gain', function () {
    $this->assertTaxed($this->income($this->sell(AssetType::Dwelling, '2025-06-01', 100_000, 150_000)), '81.3', '5%', Collection::MonthlyDeclaration, null, 2500);
});

test('car held over six months is exempt', function () {
    $outcome = $this->income($this->sell(AssetType::Car, '2026-04-01', 20_000, 22_000));

    $this->assertExempt($outcome, '82.1.ვ.ბ');
    expect($outcome->reason)->toContain('more than 6 months');
});

test('land used in business is exempt only once two years have passed since the use ended', function () {
    $sell = fn (string $ended) => $this->income(new Sell($this->person, Party::person('buyer'),
        new Asset(AssetType::Land, new DateTimeImmutable('2020-01-01'), Money::GEL(10_000), usedInBusiness: true, businessUseEndedAt: new DateTimeImmutable($ended)),
        Money::GEL(12_000), $this->today));

    $this->assertExempt($sell('2024-10-01'), '82.1.ვ.გ');
    expect($sell('2025-01-01'))->not->toBeInstanceOf(Exempt::class);
});

test('car held under six months is five percent', function () {
    $this->assertTaxed($this->income($this->sell(AssetType::Car, '2026-08-01', 20_000, 22_000)), '81.3', '5%', Collection::MonthlyDeclaration, null, 100);
});

test('shares held under two years are twenty percent monthly', function () {
    $this->assertTaxed($this->income($this->sell(AssetType::Shares, '2026-01-01', 10_000, 15_000)), '153.12', '20%', Collection::MonthlyDeclaration, null, 1000);
});

test('sale at a loss is not taxable', function () {
    $this->assertNotTaxable($this->income($this->sell(AssetType::Shares, '2026-01-01', 10_000, 8_000)), '82.4.ბ');
});

/* ── Gifts and inheritance ── */

test('gift from a parent is exempt', function () {
    $this->assertExempt($this->income(new Gift(Party::person('mum'), $this->person, Money::GEL(50_000), $this->today, HeirOrder::First)), '82.1.ზ');
});

test('gifts over one thousand a year are declared', function () {
    $this->assertExempt($this->process(new Gift(Party::person('friend'), $this->person, Money::GEL(800), $this->today))->for('income'), '82.1.თ');

    $second = $this->income(new Gift(Party::person('friend'), $this->person, Money::GEL(500), $this->today));

    $this->assertTaxed($second, '80.1, 153.6', '20%', Collection::AnnualDeclaration);
});

test('gift from an employer is withheld', function () {
    $gift = new Gift($this->company, $this->person, Money::GEL(500), $this->today, fromEmployer: true);

    $this->assertTaxed($this->income($gift), '154.1.მ', '20%', Collection::WithheldAtSource, 'acme');
});

test('inheritance from an aunt above 150k is paid over two years', function () {
    $this->assertExempt($this->income(new Inherit($this->person, Money::GEL(100_000), $this->today, HeirOrder::Fourth)), '82.1.ი');
    $this->assertTaxed($this->income(new Inherit($this->person, Money::GEL(200_000), $this->today, HeirOrder::Fourth)), '153.7', '20%', Collection::OverTwoYears);
});

/* ── Winnings, pensions, other ── */

test('small lottery win is exempt large one withheld', function () {
    $lottery = Party::company('lotto');

    $this->assertExempt($this->income($this->pay($lottery, $this->person, K::LotteryWin, 800)), '82.1.ღ');
    $this->assertTaxed($this->income($this->pay($lottery, $this->person, K::LotteryWin, 5000)), '154.1.ე', '20%', Collection::WithheldAtSource);
});

test('gaming withdrawal is five percent but exempt for foreigners', function () {
    $casino = Party::company('casino');

    $this->assertTaxed($this->income($this->pay($casino, $this->person, K::GamingAccountWithdrawal, 1000)), '154.1.ე¹', '5%', Collection::WithheldAtSource);
    $this->assertExempt($this->income($this->pay($casino, new Party('tom', PartyKind::Individual, citizenship: 'GB'), K::GamingAccountWithdrawal, 1000)), '82.1.ძ¹');
});

test('a casino tournaments win is withheld at twenty percent (154.1.ე)', function () {
    $this->assertTaxed($this->income($this->pay(Party::company('casino'), $this->person, K::TournamentWin, 5000)), '154.1.ე', '20%', Collection::WithheldAtSource, 'casino', 1000);
});

test('an international gambling tournaments win is withheld at 81.3⁴, a foreign citizens exempt over a 3,000,000 prize fund (82.1.ძ², Law №1904/5)', function () {
    $casino = Party::company('casino');
    $tom = new Party('tom', PartyKind::Individual, citizenship: 'GB');
    $win = fn (Party $payee, ?int $fund, string $day = '2026-10-30') => $this->income(new Pay($casino, $payee, K::InternationalTournamentWin, Money::GEL(10_000),
        new DateTimeImmutable($day), prizeFund: $fund === null ? null : Money::GEL($fund)));

    $this->assertTaxed($win($this->person, null), '154.1.ე', '20%', Collection::WithheldAtSource, 'casino', 2000);
    expect($win($this->person, null)->notes)->toContain('Rate set by Art. 81.3⁴.');
    $this->assertTaxed($win($this->person, 5_000_000), '154.1.ე', '20%', Collection::WithheldAtSource); // a Georgian citizen's: no exemption
    $this->assertExempt($win($tom, 3_000_001), '82.1.ძ²');
    $this->assertTaxed($win($tom, 3_000_000), '154.1.ე', '20%', Collection::WithheldAtSource, 'casino', 2000); // must exceed

    // The day before the law: no 8.57 or 81.3⁴ yet, a casino tournament's win at 81.1 and no exemption.
    $before = $win($tom, 5_000_000, '2026-10-29');
    $this->assertTaxed($before, '154.1.ე', '20%', Collection::WithheldAtSource);
    expect($before->notes)->toContain('Rate set by Art. 81.1.');

    // A non-resident's win goes to 134.1.ე, as a lottery win does; 82.1.ძ² still comes first.
    $this->assertTaxed($win(Party::foreigner('ann', 'US'), 1_000_000), '134.1.ე', '10%', Collection::WithheldAtSource);
    $this->assertExempt($win(Party::foreigner('ann', 'US'), 4_000_000), '82.1.ძ²');
});

test('a foreign citizens international tournament win needs the prize fund', function () {
    new Pay(Party::company('casino'), Party::foreigner('ann', 'US'), K::InternationalTournamentWin, Money::GEL(100), $this->today);
})->throws(InvalidArgumentException::class, 'prize fund');

test('a prize fund cannot be negative', function () {
    new Pay(Party::company('casino'), $this->person, K::InternationalTournamentWin, Money::GEL(100), $this->today, prizeFund: Money::GEL(-1));
})->throws(InvalidArgumentException::class);

test('state pension is exempt private pension withheld', function () {
    $this->assertExempt($this->income($this->pay(Party::state(), $this->person, K::StatePension, 350)), '82.1.ბ');
    $this->assertTaxed($this->income($this->pay(Party::company('fund', Status::PensionProvider), $this->person, K::Pension, 500)), '154.1.ბ', '20%', Collection::WithheldAtSource);
});

test('alimony is exempt', function () {
    $this->assertExempt($this->income($this->pay(Party::person('ex'), $this->person, K::Alimony, 500)), '82.1.დ');
});

test('tourist enterprise payout is five percent', function () {
    $hotel = Party::company('hotel', Status::TouristEnterprise);

    $this->assertTaxed($this->income($this->pay($hotel, $this->person, K::TouristHotelPayout, 2000)), '133².1', '5%', Collection::WithheldAtSource);
});

test('listed goods without waybill are three percent', function () {
    $event = new Pay($this->company, $this->person, K::GoodsSupply, Money::GEL(1000), $this->today, listedGoods: true);

    $this->assertTaxed($this->income($event), '133³.1', '3%', Collection::WithheldAtSource);
});

test('broker withholds on securities gain', function () {
    $shares = new Asset(AssetType::Shares, new DateTimeImmutable('2026-01-01'), Money::GEL(1000));
    $sale = new Sell($this->person, Party::person('buyer'), $shares, Money::GEL(1500), $this->today, Party::company('broker', Status::Broker));

    $this->assertTaxed($this->income($sale), '154.1.ლ', '20%', Collection::WithheldAtSource, 'broker', 100);
});

/* ── An individual gambling organizer's month (Art. 80.7, 80.7¹, 309.16) ── */

test('an individual running a gaming hall declares twenty percent of the months stakes less winnings', function () {
    $owner = Party::person('nika')->withKind(PartyKind::IndividualEntrepreneur);
    $outcome = $this->income(new CloseGamblingMonth($owner, 2026, 10, G::GamingHall, Money::GEL(100_000), Money::GEL(70_000)));

    $this->assertTaxed($outcome, '81.3¹', '20%', Collection::MonthlyDeclaration, taxGel: 6_000); // 80.7
    expect($outcome->base->minor)->toBe(Money::GEL(30_000)->minor)
        ->and($outcome->taxpayer)->toBe($owner)
        ->and($outcome->agent)->toBeNull()
        ->and($outcome->due->format('Y-m-d'))->toBe('2026-11-15') // 135.4, 153.11
        ->and($outcome->turnover())->toBeNull()
        ->and(implode(' ', $outcome->notes))->toContain('2026-10')->toContain('(80.7)')->toContain('153.1.ა');
});

test('an individuals online gambling is twenty percent, its foreign players part five', function () {
    $owner = Party::person('nika');

    $this->assertTaxed($this->income(new CloseGamblingMonth($owner, 2026, 3, G::OnlineGambling, Money::GEL(50_000), Money::GEL(40_000))), '81.3¹', '20%', Collection::MonthlyDeclaration, taxGel: 2_000);
    $this->assertTaxed($this->income(new CloseGamblingMonth($owner, 2026, 3, G::OnlineGambling, Money::GEL(50_000), Money::GEL(40_000), foreignPlayers: true)), '81.3³', '5%', Collection::MonthlyDeclaration, taxGel: 500); // 80.7; 81.3¹ leaves it out
});

test('an individuals online totalizator pays seven percent of its stakes, five on stakes less winnings from foreign players', function () {
    $owner = Party::person('nika');

    $domestic = $this->income(new CloseGamblingMonth($owner, 2026, 12, G::OnlineTotalizator, Money::GEL(20_000), Money::GEL(18_000)));
    $this->assertTaxed($domestic, '309.16', '7%', Collection::MonthlyDeclaration, taxGel: 1_400); // winnings not deducted
    expect($domestic->due->format('Y-m-d'))->toBe('2027-01-15')
        ->and(implode(' ', $domestic->notes))->toContain('82.1.ძ')->toContain('(309.16)');

    $foreign = $this->income(new CloseGamblingMonth($owner, 2026, 2, G::OnlineTotalizator, Money::GEL(20_000), Money::GEL(18_000), foreignPlayers: true));
    $this->assertTaxed($foreign, '81.3³', '5%', Collection::MonthlyDeclaration, taxGel: 100);
    expect(implode(' ', $foreign->notes))->toContain('foreign citizens')->toContain('(80.7¹)');
});

test('81.3¹ is 20% from 1 January 2025 and 15% from 1 January 2024, and unresolved before', function () {
    $owner = Party::person('nika');
    $hall = fn (int $year, int $month) => $this->income(new CloseGamblingMonth($owner, $year, $month, G::GamingHall, Money::GEL(10_000), Money::GEL(5_000)));

    $this->assertTaxed($hall(2025, 1), '81.3¹', '20%', Collection::MonthlyDeclaration, taxGel: 1_000); // Law №134-Iმს-XIმპ
    $this->assertTaxed($hall(2024, 12), '81.3¹', '15%', Collection::MonthlyDeclaration, taxGel: 750);  // Law №2590-XIმს-Xმპ, as restated by №4364-XIVმს-Xმპ
    $this->assertTaxed($hall(2024, 6), '81.3¹', '15%', Collection::MonthlyDeclaration, taxGel: 750);   // Law №2590-XIმს-Xმპ, from 1 June 2024

    $this->assertTaxed($hall(2024, 5), '81.3¹', '15%', Collection::MonthlyDeclaration, taxGel: 750);   // Law №3902-XIIIმს-Xმპ, from 1 January 2024
    $this->assertTaxed($hall(2024, 1), '81.3¹', '15%', Collection::MonthlyDeclaration, taxGel: 750);

    $before = $hall(2023, 12);
    expect($before)->toBeInstanceOf(Unresolved::class) // the text before Law №3902-XIIIმს-Xმპ is not recorded
        ->and($before->basis()->ref)->toBe('81.3¹')
        ->and($before->reason)->toContain('2023-12-31');
});

test('81.3³, the part from foreign citizens, begins on 1 December 2024', function () {
    $owner = Party::person('nika');
    $foreign = fn (int $month, G $activity) => $this->income(new CloseGamblingMonth($owner, 2024, $month, $activity, Money::GEL(10_000), Money::GEL(5_000), foreignPlayers: true));

    $this->assertTaxed($foreign(12, G::OnlineGambling), '81.3³', '5%', Collection::MonthlyDeclaration, taxGel: 250); // added by Law №4364-XIVმს-Xმპ
    $this->assertTaxed($foreign(12, G::OnlineTotalizator), '81.3³', '5%', Collection::MonthlyDeclaration, taxGel: 250);

    foreach ([G::OnlineGambling, G::OnlineTotalizator] as $activity) {
        $before = $foreign(11, $activity);
        expect($before)->toBeInstanceOf(Unresolved::class)
            ->and($before->basis()->ref)->toBe('81.3³')
            ->and($before->reason)->toContain('2024-11-30');
    }

    // An online totalizator's stakes are 7% (309.16, which names income tax too): as Law №2590-XIმს-Xმპ
    // restated it from 1 June 2024, and as Law №97-Iს did from 1 January 2017; before, not recorded.
    $tote = fn (int $year, int $month) => $this->income(new CloseGamblingMonth($owner, $year, $month, G::OnlineTotalizator, Money::GEL(20_000), Money::GEL(18_000)));
    $this->assertTaxed($tote(2024, 6), '309.16', '7%', Collection::MonthlyDeclaration, taxGel: 1_400);
    $this->assertTaxed($tote(2024, 5), '309.16', '7%', Collection::MonthlyDeclaration, taxGel: 1_400);
    $this->assertTaxed($tote(2017, 1), '309.16', '7%', Collection::MonthlyDeclaration, taxGel: 1_400);
    expect($tote(2016, 12))->toBeInstanceOf(Unresolved::class)
        ->and($tote(2016, 12)->reason)->toContain('2016-12-31');
});

test('an individuals month whose winnings exceed its stakes is not taxed', function () {
    $outcome = $this->income(new CloseGamblingMonth(Party::person('nika'), 2026, 5, G::GamingHall, Money::GEL(10_000), Money::GEL(12_000)));

    $this->assertNotTaxable($outcome, '80.7');
    expect($outcome->reason)->toContain('Nothing to tax for 2026-05');
});

test('a company organizer is left to profit tax, and an individuals month to income tax alone', function () {
    $this->assertNotTaxable($this->income(new CloseGamblingMonth(Party::company('hall'), 2026, 5, G::GamingHall, Money::GEL(10_000), Money::GEL(1_000))), '96');
    $this->assertNotTaxable($this->income(new CloseGamblingMonth(Party::foreignCompany('bet', 'MT'), 2026, 5, G::OnlineGambling, Money::GEL(10_000), Money::GEL(1_000))), '96');

    $report = $this->process(new CloseGamblingMonth(Party::person('nika'), 2026, 10, G::GamingHall, Money::GEL(1_000), Money::GEL(500)));
    foreach ($report->outcomes as $tax => $outcome) {
        if ($tax !== 'income') {
            expect($outcome)->toBeInstanceOf(NotTaxable::class, "$tax: $outcome");
        }
    }
    $this->assertTaxed($report->for('income'), '81.3¹', '20%', Collection::MonthlyDeclaration, taxGel: 100);
});

/* ── Allowances and refunds ── */

test('single parent allowance shelters 3000 a year', function () {
    $parent = Party::person('mother', Relief::SingleParent);

    $first = $this->process($this->pay($this->company, $parent, K::Salary, 2000))->for('income');
    $second = $this->income($this->pay($this->company, $parent, K::Salary, 3000));

    $this->assertSame(0, $first->amount->minor);
    $this->assertSame(200000, $second->base->minor);   // 1,000 of the 3,000 still sheltered
    $this->assertSame(40000, $second->amount->minor);
});

test('only the highest allowance applies when a person has several', function () {
    $person = Party::person('veteran', Relief::Veteran, Relief::SevereDisability);
    $salary = $this->income($this->pay($this->company, $person, K::Salary, 7000));

    $this->assertSame(100000, $salary->base->minor);   // 82.3: the 6,000 of 82.2.ბ, not the 3,000 of 82.2.ა
    $this->assertStringContainsString('Art. 82.2.ბ', implode(' ', $salary->notes));
});

/* 82.2.ა.ვ — budget salary in a high-mountain settlement, for a parent living there permanently. */

test('a high-mountain parent of three is sheltered on budget salary there up to 3000 a year', function () {
    $school = Party::company('school', Status::BudgetOrganization);
    $parent = Party::person('eka', Relief::HighMountainParentOfThree);
    $salary = fn (int $gel) => new Pay($school, $parent, K::Salary, Money::GEL($gel), $this->today, inHighMountainSettlement: true);

    $first = $this->process($salary(2000))->for('income');
    $second = $this->income($salary(2000));

    $this->assertSame(0, $first->amount->minor);
    $this->assertStringContainsString('Art. 82.2.ა.ვ', implode(' ', $first->notes));
    $this->assertSame(100000, $second->base->minor);   // 1,000 of the 3,000 still sheltered
    $this->assertSame(20000, $second->amount->minor);
});

test('a high-mountain parent of one or two pays half the tax on budget salary there up to 3000 a year', function () {
    $school = Party::company('school', Status::BudgetOrganization);
    $parent = Party::person('eka', Relief::HighMountainParentOfOneOrTwo);
    $salary = fn (int $gel) => new Pay($school, $parent, K::Salary, Money::GEL($gel), $this->today, inHighMountainSettlement: true);

    $first = $this->process($salary(2000))->for('income');
    $second = $this->income($salary(2000));

    $this->assertSame(20000, $first->amount->minor);    // half of 400
    $this->assertStringContainsString('cut by 50%', implode(' ', $first->notes));
    $this->assertSame(30000, $second->amount->minor);   // half the tax on the 1,000 left, full on 1,000: 100 + 200
});

test('82.2.ა.ვ reaches only budget salary for work in a high-mountain settlement', function () {
    $parent = Party::person('eka', Relief::HighMountainParentOfThree);
    $school = Party::company('school', Status::BudgetOrganization);

    $inTbilisi = $this->income(new Pay($school, $parent, K::Salary, Money::GEL(2000), $this->today));
    $private = $this->income(new Pay($this->company, $parent, K::Salary, Money::GEL(2000), $this->today, inHighMountainSettlement: true));
    $rent = $this->income(new Pay($school, $parent, K::Rent, Money::GEL(2000), $this->today, inHighMountainSettlement: true));

    $this->assertSame(40000, $inTbilisi->amount->minor);
    $this->assertSame(40000, $private->amount->minor);
    $this->assertNotSame(0, $rent->amount->minor);
});

test('82.2.ა.ვ counts only budget salary for work there, from every budget organization, towards its 3000', function () {
    $parent = Party::person('eka', Relief::HighMountainParentOfThree);
    $school = Party::company('school', Status::BudgetOrganization);
    $library = Party::company('library', Status::BudgetOrganization);
    $there = fn (Party $payer, int $gel) => new Pay($payer, $parent, K::Salary, Money::GEL($gel), $this->today, inHighMountainSettlement: true);

    // The same school's salary for work in Tbilisi, and its rent, neither get the relief nor use it up.
    $this->process(new Pay($school, $parent, K::Salary, Money::GEL(2000), $this->today));
    $this->process(new Pay($school, $parent, K::Rent, Money::GEL(2000), $this->today, inHighMountainSettlement: true));
    $first = $this->income($there($school, 2000));

    // A second budget organization's salary there shares the person's one 3,000 a year.
    $second = $this->income($there($library, 2000));

    $this->assertSame(0, $first->amount->minor);
    $this->assertSame(100000, $second->base->minor);   // 1,000 of the 3,000 left
    $this->assertSame(20000, $second->amount->minor);
});

test('82.3 picks between 82.2.ა.ვ and the other allowances by what each is worth', function () {
    $school = Party::company('school', Status::BudgetOrganization);

    // 82.2.გ excludes budget salary, so 82.2.ა.ვ shelters it; on private work there 82.2.გ's 6,000 applies.
    $resident = Party::person('eka', Relief::HighMountainResident, Relief::HighMountainParentOfThree);
    $budget = $this->income(new Pay($school, $resident, K::Salary, Money::GEL(2000), $this->today, inHighMountainSettlement: true));
    $private = $this->income(new Pay($this->company, Party::person('levan', Relief::HighMountainResident, Relief::HighMountainParentOfThree), K::Salary, Money::GEL(5000), $this->today, inHighMountainSettlement: true));

    $this->assertSame(0, $budget->amount->minor);
    $this->assertStringContainsString('Art. 82.2.ა.ვ', implode(' ', $budget->notes));
    $this->assertSame(0, $private->amount->minor);
    $this->assertStringContainsString('Art. 82.2.გ', implode(' ', $private->notes));

    // A veteran's 3,000 sheltered in full is worth more than the tax halved on 3,000.
    $veteran = Party::person('giorgi', Relief::HighMountainParentOfOneOrTwo, Relief::Veteran);
    $salary = $this->income(new Pay($school, $veteran, K::Salary, Money::GEL(3000), $this->today, inHighMountainSettlement: true));

    $this->assertSame(0, $salary->amount->minor);
    $this->assertStringContainsString('Art. 82.2.ა:', implode(' ', $salary->notes));
});

/* 82.2.გ — income from activity in a high-mountain settlement, for a person living there permanently. */

test('a high-mountain resident is sheltered on income from activity there up to 6000 a year', function () {
    $resident = Party::person('eka', Relief::HighMountainResident);
    $fee = fn (int $gel) => new Pay($this->company, $resident, K::ServiceFee, Money::GEL($gel), $this->today, inHighMountainSettlement: true);

    $first = $this->process($fee(4000))->for('income');
    $second = $this->income($fee(4000));

    $this->assertTrue($first->base->isZero());
    $this->assertStringContainsString('Art. 82.2.გ', implode(' ', $first->notes));
    $this->assertSame(200000, $second->base->minor);   // 2,000 of the 6,000 still sheltered
});

test('82.2.გ does not reach income from activity outside a high-mountain settlement', function () {
    $resident = Party::person('eka', Relief::HighMountainResident);

    $inTbilisi = $this->process($this->pay($this->company, $resident, K::Salary, 7000))->for('income');
    $there = $this->income(new Pay($this->company, $resident, K::Salary, Money::GEL(3000), $this->today, inHighMountainSettlement: true));

    $this->assertSame(140000, $inTbilisi->amount->minor);   // taxed in full
    $this->assertTrue($there->base->isZero());               // and it used none of the 6,000
});

test('82.2.გ leaves out salary from a budget organization or a state or municipal clinic there', function () {
    $resident = Party::person('eka', Relief::HighMountainResident);
    $school = Party::company('school', Status::BudgetOrganization);
    $clinic = Party::company('clinic', Status::PublicMedicalInstitution);
    $there = fn (Party $payer, K $kind) => new Pay($payer, $resident, $kind, Money::GEL(2000), $this->today, inHighMountainSettlement: true);

    $this->assertSame(40000, $this->process($there($school, K::Salary))->for('income')->amount->minor);
    $this->assertSame(40000, $this->process($there($clinic, K::Salary))->for('income')->amount->minor);

    // Other income from the clinic is activity there; the two salaries used none of the 6,000.
    $fee = $this->income(new Pay($clinic, $resident, K::ServiceFee, Money::GEL(6000), $this->today, inHighMountainSettlement: true));
    $this->assertTrue($fee->base->isZero());
});

test('a refund of income from activity there gives back its part of the 82.2.გ allowance', function () {
    $resident = Party::person('eka', Relief::HighMountainResident);
    $fee = fn (int $gel) => new Pay($this->company, $resident, K::ServiceFee, Money::GEL($gel), $this->today, inHighMountainSettlement: true);

    $first = $fee(6000);
    $this->process($first);
    $this->process(new Refund($first, $this->today));

    $this->assertTrue($this->income($fee(5000))->base->isZero());
});

test('refund reverses in proportion', function () {
    $salary = $this->pay($this->company, $this->person, K::Salary, 3000);
    $refund = $this->income(new Refund($salary, $this->today, Money::GEL(1500)));

    $this->assertInstanceOf(Taxable::class, $refund);
    $this->assertSame(-30000, $refund->amount->minor);
});

/* ── Traceability ── */

test('every rule exemption and source rule cites an article', function () {
    $root = dirname(__DIR__, 2) . '/src/IncomeTax';
    $checked = 0;

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root)) as $file) {
        if ($file->getExtension() !== 'php' || !preg_match('#/(Rule|Source)/#', $file->getPathname())) {
            continue;
        }

        $class = 'GeorgianTax\\IncomeTax\\' . str_replace(['/', '.php'], ['\\', ''], substr($file->getPathname(), strlen($root) + 1));
        $reflection = new ReflectionClass($class);

        if ($reflection->isInterface()) {
            continue;
        }

        $this->assertNotEmpty($reflection->getAttributes(Article::class), "$class has no #[Article].");
        $checked++;
    }

    $this->assertGreaterThan(20, $checked);
});
