<?php

declare(strict_types=1);

use GeorgianTax\Domain\Asset\Asset;
use GeorgianTax\Domain\Asset\AssetType;
use GeorgianTax\Domain\Event\CloseGamblingMonth;
use GeorgianTax\Domain\Event\CloseNonResidentYear;
use GeorgianTax\Domain\Event\CloseYear;
use GeorgianTax\Domain\Event\GamblingActivity as G;
use GeorgianTax\Domain\Event\Expense;
use GeorgianTax\Domain\Event\ExpenseNature;
use GeorgianTax\Domain\Event\Gift;
use GeorgianTax\Domain\Event\NonMarketDeal;
use GeorgianTax\Domain\Event\NonResidentIncome as NR;
use GeorgianTax\Domain\Event\Pay;
use GeorgianTax\Domain\Event\PayProfitInstalment;
use GeorgianTax\Domain\Event\SelfSupply;
use GeorgianTax\Domain\Event\SelfSupplyReason;
use GeorgianTax\Domain\Event\Sell;
use GeorgianTax\Domain\Income\ExemptProfit;
use GeorgianTax\Domain\Income\IncomeKind as K;
use GeorgianTax\Domain\Party\Party;
use GeorgianTax\Domain\Party\PartyKind;
use GeorgianTax\Domain\Party\Residency;
use GeorgianTax\Domain\Party\Status;
use Mchekhashvili\TaxLegislation\Engine\Outcome\Collection;
use Mchekhashvili\TaxLegislation\Engine\Outcome\Levied;
use Mchekhashvili\TaxLegislation\Engine\Outcome\NotTaxable;
use Mchekhashvili\TaxLegislation\Engine\Outcome\Unresolved;
use Mchekhashvili\TaxLegislation\Law\Article;
use GeorgianTax\ProfitTax\ProfitTax;
use GeorgianTax\Tests\Support\ProfitTaxCase;
use Mchekhashvili\Money\Money;

/** One test per row of the profit tax section of docs/CATALOGUE.md. */
uses(ProfitTaxCase::class);

/* ── Distributions ── */

test('dividend is taxed at 15 percent grossed up', function () {
    $report = $this->process($this->dividend($this->company, $this->owner, 850));

    $this->assertTaxed($report->for('profit'), '98¹.1', '15%', base: 1000, tax: 150);
    $this->assertTaxed($report->for('income'), '130.1', '5%', base: 850, tax: 42.5); // and the partner's withholding
});

test('dividend to a resident company is not a distribution', function () {
    $this->assertNotTaxable($this->profit($this->dividend($this->company, Party::company('holding'), 1000)), '98¹.2.გ');
});

test('dividend out of foreign dividends is exempt', function () {
    $event = new Pay($this->company, $this->owner, K::Dividend, Money::GEL(1000), $this->today, fromExemptProfit: ExemptProfit::ForeignDividends);

    $this->assertExempt($this->profit($event), '98¹.2.ე');
});

test('international company pays five percent', function () {
    $intl = Party::company('intl', Status::InternationalCompany);

    $this->assertTaxed($this->profit($this->dividend($intl, $this->owner, 950)), '23.10', '5%', base: 1000, tax: 50);
});

test('an international companys non-business cost and representation over the limit are taxed at 23.10 (23.9, 97.1.ბ–დ)', function () {
    $intl = Party::company('intl', Status::InternationalCompany);
    $this->books->set($intl, 2025, revenue: Money::GEL(100_000), costs: Money::GEL(90_000)); // 98⁴.2: limit 1,000

    $this->assertTaxed($this->profit(new Expense($intl, Money::GEL(95), $this->today, ExpenseNature::Undocumented)), '23.10', '5%', base: 100, tax: 5);
    $this->assertNotTaxable($this->profit(new Expense($intl, Money::GEL(1000), $this->today, ExpenseNature::Representation)), '98⁴');

    $over = $this->profit(new Expense($intl, Money::GEL(95), $this->today, ExpenseNature::Representation)); // 1,095 spent in all
    $this->assertTaxed($over, '98⁴', '5%', base: 100, tax: 5);
    expect($over->notes)->toContain("At 23.10's rate: an international company's object is 97.1's (23.9), which names representation over the limit (97.1.დ).")
        ->and($over->notes)->toContain("Only the 95.00 GEL above this year's limit of 1000.00 GEL (1% of last year's revenue) is taxed.");
});

test('a virtual asset trading platform and its broker pay five percent from 1 February 2027 (23².4)', function () {
    foreach ([Status::VirtualAssetPlatform, Status::VirtualAssetBroker] as $status) {
        $vasp = Party::company('vasp', $status);
        $on = fn (string $day) => $this->profit(new Pay($vasp, $this->owner, K::Dividend, Money::GEL(950), new DateTimeImmutable($day)));

        $taxed = $on('2027-02-01');
        $this->assertTaxed($taxed, '23².4', '5%', base: 1000, tax: 50);
        expect($taxed->notes)->toContain(\GeorgianTax\ProfitTax\Outflow::VIRTUAL_ASSET_NOTE);

        // Before 23² takes effect (Law №1975-VIმს-XIმპ), such a company is taxed as any other.
        $this->assertTaxed($on('2027-01-31'), '98¹.1', '15%', base: 950 / 0.85);
    }
});

test('a virtual asset platforms dividend out of profit before its status is taxed at 98.1 (309.148)', function () {
    foreach ([Status::VirtualAssetPlatform, Status::VirtualAssetBroker] as $status) {
        $vasp = new Party('vasp', PartyKind::Company, statuses: [$status], statusSince: [$status->name => new DateTimeImmutable('2027-05-10')]);
        $dividend = fn (?int $year, ?int $month = null) => $this->profit(new Pay($vasp, $this->owner, K::Dividend, Money::GEL(850), new DateTimeImmutable('2027-09-01'), profitYear: $year, profitMonth: $month));

        // April 2027, a month before the status: the general rules, grossed up by 0.85.
        $before = $dividend(2027, 4);
        $this->assertTaxed($before, '309.148', '15%', base: 1000, tax: 150);
        expect($before->notes)->toContain('The dividend is paid out of the net profit of April 2027, before the status was granted: 23².4 does not reach it (309.148), so it is taxed by the general rules (98.1).');
        $this->assertTaxed($dividend(2026), '309.148', '15%', base: 1000, tax: 150);

        // June 2027, after the status: 23².4.
        $this->assertTaxed($dividend(2027, 6), '23².4', '5%', base: 850 / 0.95);
        $this->assertTaxed($dividend(2028), '23².4', '5%', base: 850 / 0.95);

        // May 2027 — the month the status was granted in, after its first day — and 2027 given as a year alone.
        foreach ([$dividend(2027, 5), $dividend(2027)] as $unsettled) {
            expect($unsettled)->toBeInstanceOf(Unresolved::class)
                ->and($unsettled->basis()->ref)->toBe('309.148')
                ->and($unsettled->reason)->toContain('the period the status was granted in');
        }

        // Without the profit's period, the dividend is taken to be of the regime's profit.
        $this->assertTaxed($dividend(null), '23².4', '5%', base: 850 / 0.95);
    }
});

test('a status granted on the first day of a month reaches that months profit (309.148)', function () {
    $onFirst = new Party('vasp', PartyKind::Company, statuses: [Status::VirtualAssetPlatform], statusSince: ['VirtualAssetPlatform' => new DateTimeImmutable('2027-06-01')]);
    $onNewYear = new Party('vasp', PartyKind::Company, statuses: [Status::VirtualAssetPlatform], statusSince: ['VirtualAssetPlatform' => new DateTimeImmutable('2028-01-01')]);
    $pay = fn (Party $p, int $year, ?int $month = null) => $this->profit(new Pay($p, $this->owner, K::Dividend, Money::GEL(950), new DateTimeImmutable('2028-03-01'), profitYear: $year, profitMonth: $month));

    $this->assertTaxed($pay($onFirst, 2027, 6), '23².4', '5%', base: 1000, tax: 50);
    $this->assertTaxed($pay($onFirst, 2027, 5), '309.148', '15%', base: 950 / 0.85);
    $this->assertTaxed($pay($onNewYear, 2028), '23².4', '5%', base: 1000, tax: 50);
    $this->assertTaxed($pay($onNewYear, 2027), '309.148', '15%', base: 950 / 0.85);
});

test('a profit month needs a profit year and lies in 1 to 12', function () {
    $vasp = Party::company('vasp', Status::VirtualAssetPlatform);

    expect(fn () => new Pay($vasp, $this->owner, K::Dividend, Money::GEL(1), new DateTimeImmutable('2027-09-01'), profitMonth: 4))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new Pay($vasp, $this->owner, K::Dividend, Money::GEL(1), new DateTimeImmutable('2027-09-01'), profitYear: 2027, profitMonth: 13))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new Pay($vasp, $this->owner, K::Dividend, Money::GEL(1), new DateTimeImmutable('2027-09-01'), profitYear: 2027, profitMonth: 0))->toThrow(InvalidArgumentException::class);
});

test('a virtual asset platforms non-business cost and representation over the limit are taxed at 23².4 (97.1.ბ–დ)', function () {
    $vasp = Party::company('vasp', Status::VirtualAssetPlatform);
    $day = new DateTimeImmutable('2027-03-10');
    $this->books->set($vasp, 2026, revenue: Money::GEL(100_000), costs: Money::GEL(90_000)); // 98⁴.2: limit 1,000

    $this->assertTaxed($this->profit(new Expense($vasp, Money::GEL(95), $day, ExpenseNature::Undocumented)), '23².4', '5%', base: 100, tax: 5);

    $over = $this->profit(new Expense($vasp, Money::GEL(1095), $day, ExpenseNature::Representation));
    $this->assertTaxed($over, '98⁴', '5%', base: 100, tax: 5);
    expect($over->notes)->toContain("At 23².4's rate: 97.1.დ is among the outflows 23².4 names.");
});

test('free zone company is exempt', function () {
    $this->assertExempt($this->profit($this->dividend(Party::company('fiz', Status::FreeIndustrialZone), $this->owner, 1000)), '99.1.ნ');
});

test('a company in bankruptcy is exempt, but not an electricity distributor (309.57)', function () {
    $this->assertExempt($this->profit($this->dividend(Party::company('bust', Status::Bankrupt), $this->owner, 1000)), '99.1.ფ');
    $this->assertTaxed($this->profit($this->dividend(Party::company('grid', Status::Bankrupt, Status::ElectricityDistributor), $this->owner, 850)), '98¹.1', '15%', base: 1000, tax: 150);
});

test('banks are taxed on annual profit not distributions', function () {
    $this->assertNotTaxable($this->profit($this->dividend(Party::company('bank', Status::CreditInstitution), $this->owner, 1000)), '97.12');
});

test('below market sale to a related party is a deemed distribution', function () {
    $deal = new NonMarketDeal($this->company, Party::person('brother'), Money::GEL(600), Money::GEL(1000), $this->today);

    $this->assertTaxed($this->profit($deal), '98¹.4', '15%', base: 400 / 0.85);
});

/* ── Expenses ── */

test('non business expense is taxed', function () {
    $this->assertTaxed($this->profit($this->expense(850, ExpenseNature::NotForProfit)), '98².1.ბ', '15%', base: 1000, tax: 150);
});

test('loan to an individual is taxed unless the lender is licensed', function () {
    $this->assertTaxed($this->profit($this->expense(850, ExpenseNature::LoanToIndividualOrNonResident)), '98².3.ზ', '15%');

    $bank = Party::company('mfo', Status::LicensedFinancialInstitution);
    $this->assertNotTaxable($this->profit(new Expense($bank, Money::GEL(850), $this->today, ExpenseNature::LoanToIndividualOrNonResident)), '98².3.ზ');
});

test('representation is taxed only above one percent of last years revenue', function () {
    $this->books->set($this->company, 2025, revenue: Money::GEL(100_000), costs: Money::GEL(90_000)); // 98⁴.2: limit 1,000

    $this->assertNotTaxable($this->process($this->expense(800, ExpenseNature::Representation))->for('profit'), '98⁴');
    $this->assertTaxed($this->profit($this->expense(500, ExpenseNature::Representation)), '98⁴', '15%', base: 300 / 0.85);
});

test('representation is measured against last years costs when they exceeded revenue', function () {
    $this->books->set($this->company, 2025, revenue: Money::GEL(100_000), costs: Money::GEL(150_000)); // 98⁴.2: limit 1,500

    $within = $this->process($this->expense(1200, ExpenseNature::Representation))->for('profit');
    $this->assertNotTaxable($within, '98⁴');
    expect($within->reason)->toContain("1500.00 GEL (1% of last year's costs)");

    $over = $this->profit($this->expense(500, ExpenseNature::Representation));
    $this->assertTaxed($over, '98⁴', '15%', base: 200 / 0.85);
    expect($over->notes)->toContain("Only the 200.00 GEL above this year's limit of 1500.00 GEL (1% of last year's costs) is taxed.");
});

test('representation with costs equal to revenue is measured against revenue', function () {
    $this->books->set($this->company, 2025, revenue: Money::GEL(100_000), costs: Money::GEL(100_000)); // 98⁴.2: costs do not exceed revenue

    expect($this->profit($this->expense(1000, ExpenseNature::Representation))->reason)->toContain("(1% of last year's revenue)");
});

test('representation within one known figure needs no other', function () {
    // 98⁴.2: the limit is 1% of the larger of the two, so 1% of either is at least the limit's floor
    $this->books->set($this->company, 2025, revenue: Money::GEL(100_000));
    $this->assertNotTaxable($this->profit($this->expense(500, ExpenseNature::Representation)), '98⁴');

    $this->books->set($this->company, 2025, costs: Money::GEL(100_000)); // revenue now unknown; 1,000 spent in all
    $this->assertNotTaxable($this->profit($this->expense(500, ExpenseNature::Representation)), '98⁴');
});

test('representation over one known figure waits for the other', function () {
    $this->books->set($this->company, 2025, revenue: Money::GEL(100_000)); // costs not given

    $over = $this->profit($this->expense(1500, ExpenseNature::Representation));
    expect($over)->toBeInstanceOf(Unresolved::class)
        ->and($over->basis()->ref)->toBe('98⁴')
        ->and($over->reason)->toContain("if last year's costs exceeded it");

    $this->books->set($this->company, 2025, costs: Money::GEL(100_000)); // revenue not given
    expect($this->profit($this->expense(1500, ExpenseNature::Representation)))->toBeInstanceOf(Unresolved::class);
});

test('representation with no figures for last year is unresolved', function () {
    $outcome = $this->profit($this->expense(100, ExpenseNature::Representation));

    expect($outcome)->toBeInstanceOf(Unresolved::class)
        ->and($outcome->reason)->toContain('or of its costs if they exceeded it');
});

test('representation in the founding year waits for year end', function () {
    $this->books->founded($this->company, 2026);

    $this->assertInstanceOf(Unresolved::class, $this->profit($this->expense(500, ExpenseNature::Representation)));
});

/* ── Free supplies ── */

test('gift to a foreign company is taxed', function () {
    $this->assertTaxed($this->profit(new Gift($this->company, Party::foreignCompany('gmbh', 'DE'), Money::GEL(850), $this->today)), '98³', '15%', base: 1000);
});

test('gift to an individual is left to income tax', function () {
    $report = $this->process(new Gift($this->company, $this->owner, Money::GEL(5000), $this->today));

    $this->assertNotTaxable($report->for('profit'), '98³.3.ბ');
    $this->assertTaxed($report->for('income'), '154.1.მ', '20%');
});

test('gift to another resident company is not taxed', function () {
    $this->assertNotTaxable($this->profit(new Gift($this->company, Party::company('friend'), Money::GEL(1000), $this->today)), '98³.3.ზ');
});

test('charity is free up to ten percent of last years net profit', function () {
    $this->books->set($this->company, 2025, netProfit: Money::GEL(50_000)); // limit 5,000
    $charity = new Party('red-cross', PartyKind::Organization, statuses: [Status::CharityOrganization]);

    $this->assertNotTaxable($this->process(new Gift($this->company, $charity, Money::GEL(4000), $this->today))->for('profit'), '98³.3.ა');
    $this->assertTaxed($this->profit(new Gift($this->company, $charity, Money::GEL(2000), $this->today)), '98³', '15%');
});

test('inventory shortage is a free supply', function () {
    $this->assertTaxed($this->profit(new SelfSupply($this->company, Money::GEL(850), $this->today, SelfSupplyReason::Shortage)), '98³', '15%', base: 1000);
});

/* ── Banks and lenders: the year's profit (Art. 97.12, 98.4) ── */

test('a bank pays twenty percent of the years gross income less deductions', function () {
    $bank = Party::company('bank', Status::CreditInstitution);
    $outcome = $this->profit(new CloseYear($bank, 2026, Money::GEL(5_000_000), Money::GEL(3_000_000)));

    $this->assertTaxed($outcome, '98.4', '20%', base: 2_000_000, tax: 400_000); // not grossed up: 97.10 is for 97.1–3
    expect($outcome->collection)->toBe(Collection::AnnualDeclaration)
        ->and($outcome->due->format('Y-m-d'))->toBe('2027-04-01') // 153.1, 62.2
        ->and($outcome->taxpayer)->toBe($bank)
        ->and($outcome->turnover())->toBeNull();
});

test('a microfinance organization or lender is taxed on the year too', function () {
    $mfo = Party::company('mfo', Status::CreditInstitution, Status::LicensedFinancialInstitution);

    $this->assertTaxed($this->profit(new CloseYear($mfo, 2025, Money::GEL(800), Money::GEL(300))), '98.4', '20%', base: 500, tax: 100);
});

test('earlier losses still carried are set against the years profit', function () {
    $bank = Party::company('bank', Status::CreditInstitution);
    $outcome = $this->profit(new CloseYear($bank, 2026, Money::GEL(1_000), Money::GEL(400), lossesCarried: Money::GEL(250)));

    $this->assertTaxed($outcome, '98.4', '20%', base: 350, tax: 70);
    expect(implode(' ', $outcome->notes))->toContain('250.00 GEL (121.4)');
});

test('losses that cover the whole profit leave nothing to tax and the rest carried', function () {
    $bank = Party::company('bank', Status::CreditInstitution);
    $outcome = $this->profit(new CloseYear($bank, 2026, Money::GEL(1_000), Money::GEL(400), lossesCarried: Money::GEL(900)));

    $this->assertNotTaxable($outcome, '121.4');
    expect($outcome->reason)->toContain('300.00 GEL still carried');
});

test('a year whose deductions exceed gross income is not taxed and adds to the losses carried', function () {
    $bank = Party::company('bank', Status::CreditInstitution);
    $outcome = $this->profit(new CloseYear($bank, 2026, Money::GEL(1_000), Money::GEL(1_600), lossesCarried: Money::GEL(100)));

    $this->assertNotTaxable($outcome, '121.4');
    expect($outcome->reason)->toContain('excess of 600.00 GEL')->toContain('Losses carried into 2027: 700.00 GEL');
});

test('current payments are credited against the years tax', function () {
    $bank = Party::company('bank', Status::CreditInstitution);
    $notes = fn (int $paid) => implode(' ', $this->profit(new CloseYear($bank, 2026, Money::GEL(1_000), Money::GEL(0), currentPayments: Money::GEL($paid)))->notes);

    expect($notes(150))->toContain('50.00 GEL left to pay by 2027-04-01') // 200 tax
        ->and($notes(260))->toContain('60.00 GEL overpaid');
});

test('a year before 2023 is left unresolved', function () {
    $year = fn (int $year) => $this->profit(new CloseYear(Party::company('bank', Status::CreditInstitution), $year, Money::GEL(1_000), Money::GEL(0)));

    expect($year(2022))->toBeInstanceOf(Unresolved::class)
        ->and($year(2022)->basis()->ref)->toBe('309.95');
    $this->assertTaxed($year(2023), '98.4', '20%', tax: 200); // 309.94
});

test('only banks and lenders are taxed on the year', function () {
    $this->assertNotTaxable($this->profit(new CloseYear($this->company, 2026, Money::GEL(1_000), Money::GEL(0))), '97.1');
    $this->assertNotTaxable($this->profit(new CloseYear(Party::foreignCompany('bank', 'DE'), 2026, Money::GEL(1_000), Money::GEL(0))), '96');
});

test('no other tax is charged on a closed year', function () {
    $report = $this->taxEngine()->process(new CloseYear(Party::company('bank', Status::CreditInstitution), 2026, Money::GEL(1_000), Money::GEL(0)));

    expect($report->outcomes->keys()->all())->toContain('vat', 'income', 'excise', 'import', 'property');
    foreach ($report->outcomes as $tax => $outcome) {
        if ($tax !== 'profit') {
            expect($outcome)->toBeInstanceOf(NotTaxable::class, "$tax: $outcome");
        }
    }
    $this->assertTaxed($report->for('profit'), '98.4', '20%', tax: 200);
});

test('a closed years figures cannot be negative', function () {
    new CloseYear(Party::company('bank', Status::CreditInstitution), 2026, Money::GEL(1_000), Money::GEL(-1));
})->throws(InvalidArgumentException::class);

/* ── Current payments (Art. 155) ── */

test('a bank pays a quarter of last years tax by the 15th of May, July, September and December', function () {
    $bank = Party::company('bank', Status::CreditInstitution);

    foreach ([1 => '2026-05-15', 2 => '2026-07-15', 3 => '2026-09-15', 4 => '2026-12-15'] as $n => $day) {
        $payment = $this->profit(new PayProfitInstalment($bank, 2026, $n, Money::GEL(400_000)));

        expect($payment)->toBeInstanceOf(Levied::class, (string) $payment)
            ->and($payment->basis()->ref)->toBe('155.1')
            ->and($payment->amount->minor)->toBe(10_000_000) // 25% of 400,000
            ->and($payment->due->format('Y-m-d'))->toBe($day) // 155.1.ა–დ
            ->and($payment->collection)->toBe(Collection::AnnualDeclaration)
            ->and($payment->taxpayer)->toBe($bank);
    }

    expect(implode(' ', $payment->notes))->toContain('credited against it (155.6)')->toContain('1 April 2027');
});

test('a non-resident company taxed on its year makes current payments too', function () {
    $payment = $this->profit(new PayProfitInstalment(Party::foreignCompany('landlord', 'DE'), 2026, 2, Money::GEL(1_000)));

    expect($payment)->toBeInstanceOf(Levied::class, (string) $payment)
        ->and($payment->amount->minor)->toBe(25_000)
        ->and(implode(' ', $payment->notes))->toContain('(97.5, 97.11)');
});

test('a company taxed on what it pays out makes no current payment, nor an individual', function () {
    $this->assertNotTaxable($this->profit(new PayProfitInstalment($this->company, 2026, 1, Money::GEL(1_000))), '155.1');
    $this->assertNotTaxable($this->profit(new PayProfitInstalment(Party::company('hall', Status::GamblingOrganizer), 2026, 1, Money::GEL(1_000))), '155.1');
    $this->assertNotTaxable($this->profit(new PayProfitInstalment(Party::person('gia')->withKind(PartyKind::IndividualEntrepreneur), 2026, 1, Money::GEL(1_000))), '96');
});

test('no profit tax last year means no current payments', function () {
    $this->assertNotTaxable($this->profit(new PayProfitInstalment(Party::company('bank', Status::CreditInstitution), 2026, 1, Money::GEL(0))), '155.2');
});

test('an expected fall of half the profit, told before the due day, lets the bank pay nothing', function () {
    $bank = Party::company('bank', Status::CreditInstitution);
    $event = fn (string $told, int $expected = 1_000_000) => new PayProfitInstalment($bank, 2026, 1, Money::GEL(400_000),
        lastYearProfit: Money::GEL(2_000_000), expectedProfit: Money::GEL($expected), notifiedOn: new DateTimeImmutable($told));

    $this->assertNotTaxable($this->profit($event('2026-05-14')), '155.3');

    $onTheDay = $this->profit($event('2026-05-15')); // not before the term arrived
    expect($onTheDay)->toBeInstanceOf(Levied::class)
        ->and($onTheDay->basis()->ref)->toBe('155.1')
        ->and(implode(' ', $onTheDay->notes))->toContain('not before the payment fell due');

    $lessThanHalf = $this->profit($event('2026-05-01', 1_000_001));
    expect($lessThanHalf->amount->minor)->toBe(10_000_000)
        ->and(implode(' ', $lessThanHalf->notes))->toContain('not at least 50% below');
});

test('one notice serves the later payments, and the bank may pay the amount it chose', function () {
    $bank = Party::company('bank', Status::CreditInstitution);
    $event = new PayProfitInstalment($bank, 2026, 3, Money::GEL(400_000), Money::GEL(2_000_000), Money::GEL(600_000),
        new DateTimeImmutable('2026-05-10'), reducedTo: Money::GEL(30_000));

    $payment = $this->profit($event);

    expect($payment)->toBeInstanceOf(Levied::class)
        ->and($payment->basis()->ref)->toBe('155.3')
        ->and($payment->amount->minor)->toBe(3_000_000)
        ->and($payment->due->format('Y-m-d'))->toBe('2026-09-15')
        ->and(implode(' ', $payment->notes))->toContain('(155.4)');

    $more = $this->profit(new PayProfitInstalment($bank, 2026, 3, Money::GEL(400_000), Money::GEL(2_000_000), Money::GEL(600_000),
        new DateTimeImmutable('2026-05-10'), reducedTo: Money::GEL(100_001)));
    expect($more->basis()->ref)->toBe('155.1')
        ->and($more->amount->minor)->toBe(10_000_000);
});

test('with the rate changed, the payment may be a quarter of last years profit at this years rate', function () {
    $payment = $this->profit(new PayProfitInstalment(Party::company('bank', Status::CreditInstitution), 2026, 4, Money::GEL(400_000), atCurrentRate: Money::GEL(300_000)));

    expect($payment->basis()->ref)->toBe('155.5')
        ->and($payment->amount->minor)->toBe(7_500_000);
});

test('no other tax is charged on a current payment of profit tax', function () {
    $report = $this->taxEngine()->process(new PayProfitInstalment(Party::company('bank', Status::CreditInstitution), 2026, 1, Money::GEL(1_000)));

    foreach ($report->outcomes as $tax => $outcome) {
        if ($tax !== 'profit') {
            expect($outcome)->toBeInstanceOf(NotTaxable::class, "$tax: $outcome");
        }
    }
    expect($report->totalTax()->minor)->toBe(25_000);
});

test('a non-resident companys year credits its current payments', function () {
    $outcome = $this->profit(new CloseNonResidentYear(Party::foreignCompany('landlord', 'DE'), 2026, NR::Rent, Money::GEL(10_000), Money::GEL(2_000), currentPayments: Money::GEL(1_000)));

    $this->assertTaxed($outcome, '98.1', '15%', base: 8_000, tax: 1_200);
    expect(implode(' ', $outcome->notes))->toContain('200.00 GEL left to pay by 2027-04-01');
});

test('a year has four current payments, and the 155.3 profits come in pairs', function () {
    $bank = Party::company('bank', Status::CreditInstitution);

    expect(fn () => new PayProfitInstalment($bank, 2026, 5, Money::GEL(1_000)))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new PayProfitInstalment($bank, 2026, 1, Money::GEL(-1)))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new PayProfitInstalment($bank, 2026, 1, Money::GEL(1_000), expectedProfit: Money::GEL(10)))->toThrow(InvalidArgumentException::class);
});

/* ── Gambling organizers: the month (Art. 97.9–9³, 98.5–6, 309.16) ── */

test('a gaming hall pays twenty percent of the months stakes less winnings', function () {
    $hall = Party::company('hall', Status::GamblingOrganizer);
    $outcome = $this->profit(new CloseGamblingMonth($hall, 2026, 10, G::GamingHall, Money::GEL(100_000), Money::GEL(70_000)));

    $this->assertTaxed($outcome, '98.6', '20%', base: 30_000, tax: 6_000); // 97.9¹; not grossed up: 97.10 is for 97.1–3
    expect($outcome->collection)->toBe(Collection::MonthlyDeclaration)
        ->and($outcome->due->format('Y-m-d'))->toBe('2026-11-15') // 135.4, 153.10
        ->and($outcome->taxpayer)->toBe($hall)
        ->and($outcome->turnover())->toBeNull()
        ->and(implode(' ', $outcome->notes))->toContain('2026-10')->toContain('(97.9¹)');
});

test('online gambling is taxed like a gaming hall, and its foreign players part at five percent', function () {
    $casino = Party::company('casino', Status::GamblingOrganizer);

    $this->assertTaxed($this->profit(new CloseGamblingMonth($casino, 2026, 3, G::OnlineGambling, Money::GEL(50_000), Money::GEL(40_000))), '98.6', '20%', base: 10_000, tax: 2_000);
    $this->assertTaxed($this->profit(new CloseGamblingMonth($casino, 2026, 3, G::OnlineGambling, Money::GEL(50_000), Money::GEL(40_000), foreignPlayers: true)), '98.5', '5%', base: 10_000, tax: 500); // 97.9¹, 98.5
});

test('an online totalizator pays seven percent of the months stakes, winnings not deducted', function () {
    $outcome = $this->profit(new CloseGamblingMonth(Party::company('tote'), 2026, 12, G::OnlineTotalizator, Money::GEL(20_000), Money::GEL(18_000)));

    $this->assertTaxed($outcome, '309.16', '7%', base: 20_000, tax: 1_400); // 97.9
    expect($outcome->due->format('Y-m-d'))->toBe('2027-01-15'); // 309.16, 135.3
});

test('an online totalizators foreign players part is stakes less winnings at five percent', function () {
    $outcome = $this->profit(new CloseGamblingMonth(Party::company('tote'), 2026, 2, G::OnlineTotalizator, Money::GEL(20_000), Money::GEL(18_000), foreignPlayers: true));

    $this->assertTaxed($outcome, '98.5', '5%', base: 2_000, tax: 100);
    expect(implode(' ', $outcome->notes))->toContain('foreign citizens')->toContain('(97.9³)');
});

test('98.6 begins on 1 January 2025, and in 2024 a gaming halls month is taxed at 98.1', function () {
    $hall = Party::company('hall', Status::GamblingOrganizer);
    $month = fn (int $year, int $m, G $activity = G::GamingHall) => $this->profit(new CloseGamblingMonth($hall, $year, $m, $activity, Money::GEL(10_000), Money::GEL(5_000)));

    $this->assertTaxed($month(2025, 1), '98.6', '20%', base: 5_000, tax: 1_000); // Law №134-Iმს-XIმპ of 13.12.2024 added 98.6, from 1 January 2025 (its Art. 2)

    // Law №3902-XIIIმს-Xმპ, from 1 January 2024: 97.9¹'s object, at 98.1's 15% (98.3 deleted).
    foreach ([[2024, 12, G::OnlineGambling], [2024, 6, G::GamingHall], [2024, 5, G::GamingHall], [2024, 1, G::OnlineGambling]] as [$year, $m, $activity]) {
        $outcome = $month($year, $m, $activity);
        $this->assertTaxed($outcome, '98.1', '15%', base: 5_000, tax: 750);
        expect($outcome->due->format('Y-m-d'))->toBe(sprintf('%d-%02d-15', $m === 12 ? $year + 1 : $year, $m === 12 ? 1 : $m + 1)) // 153.10
            ->and(implode(' ', $outcome->notes))->toContain('98.6 is not in force')->toContain('(97.9¹)');
    }

    // Before it, 97.9¹ did not name a gaming hall (see the test of 2022–2023 below).
    $this->assertNotTaxable($month(2023, 12), '97.1');

    // A losing month in 2024 has nothing to tax either.
    $this->assertNotTaxable($this->profit(new CloseGamblingMonth($hall, 2024, 3, G::GamingHall, Money::GEL(5_000), Money::GEL(6_000))), '97.9¹');

    // The foreign players' part has no rate of its own before 98.5, so it stays unresolved.
    expect($this->profit(new CloseGamblingMonth($hall, 2024, 11, G::OnlineGambling, Money::GEL(10_000), Money::GEL(5_000), foreignPlayers: true))->basis()->ref)->toBe('98.5');

    // The other gambling rates are untouched by that law.
    $this->assertTaxed($this->profit(new CloseGamblingMonth(Party::company('tote'), 2024, 12, G::OnlineTotalizator, Money::GEL(20_000), Money::GEL(18_000))), '309.16', '7%', base: 20_000, tax: 1_400);
});

test('online gambling is taxed at 98.3 in 2022 and 2023, and before 2022 it has no monthly object', function () {
    $casino = Party::company('casino', Status::GamblingOrganizer);
    $month = fn (int $year, int $m, G $activity = G::OnlineGambling) => $this->profit(new CloseGamblingMonth($casino, $year, $m, $activity, Money::GEL(10_000), Money::GEL(6_000)));

    // Law №1191-VIIრს-Xმპ of 22.12.2021, from 1 January 2022: 97.9¹, stakes less winnings, at 10% (98.3).
    foreach ([[2023, 12], [2022, 1]] as [$year, $m]) {
        $outcome = $month($year, $m);
        $this->assertTaxed($outcome, '98.3', '10%', base: 4_000, tax: 400); // not grossed up (97.10)
        expect($outcome->collection)->toBe(Collection::MonthlyDeclaration)
            ->and($outcome->due->format('Y-m-d'))->toBe($m === 12 ? '2024-01-15' : '2022-02-15') // 135.4, 153
            ->and(implode(' ', $outcome->notes))->toContain('(97.9¹)')->toContain('Law №1191-VIIრს-Xმპ');
    }

    // Before it: no 97.9¹; the profit taxed on distribution (97.1, 309.133).
    $early = $month(2021, 12);
    $this->assertNotTaxable($early, '97.1');
    expect($early->reason)->toContain('Law №1191-VIIრს-Xმპ')->toContain('309.133');
    $this->assertNotTaxable($month(2017, 1), '97.1');

    // A gaming hall had no monthly object before Law №3902-XIIIმს-Xმპ; its distribution was exempt (99.1.ს).
    foreach ([[2023, 6], [2022, 1], [2019, 3]] as [$year, $m]) {
        $hall = $month($year, $m, G::GamingHall);
        $this->assertNotTaxable($hall, '97.1');
        expect($hall->reason)->toContain('99.1.ს')->toContain('Law №3902-XIIIმს-Xმპ');
    }

    // Before 98.1's first day here, the earlier profit tax is not recorded.
    foreach ([G::OnlineGambling, G::GamingHall] as $activity) {
        $old = $month(2016, 12, $activity);
        expect($old)->toBeInstanceOf(Unresolved::class)
            ->and($old->basis()->ref)->toBe('97.9¹')
            ->and($old->reason)->toContain('2016-12-31');
    }

    // The foreign players' part still has no rate of its own before 98.5 (a caller should not split it).
    expect($this->profit(new CloseGamblingMonth($casino, 2023, 5, G::OnlineGambling, Money::GEL(10_000), Money::GEL(6_000), foreignPlayers: true))->basis()->ref)->toBe('98.5');
});

test('98.3 is deleted from 1 January 2024', function () {
    $rates = app(\Mchekhashvili\TaxLegislation\Rates\CountryTables::class)->rates('GE');

    expect($rates->rate('98.3', new DateTimeImmutable('2023-12-31'))->percent)->toBe(10.0)
        ->and(fn () => $rates->rate('98.3', new DateTimeImmutable('2024-01-01')))->toThrow(OutOfBoundsException::class)
        ->and(fn () => $rates->rate('98.3', new DateTimeImmutable('2021-12-31')))->toThrow(OutOfBoundsException::class);
});

test('309.16 is seven percent of the stakes from 1 January 2017, and 98.5 begins on 1 December 2024', function () {
    $tote = Party::company('tote');
    $month = fn (int $m, bool $foreign, int $year = 2024) => $this->profit(new CloseGamblingMonth($tote, $year, $m, G::OnlineTotalizator, Money::GEL(20_000), Money::GEL(18_000), foreignPlayers: $foreign));

    $this->assertTaxed($month(6, false), '309.16', '7%', base: 20_000, tax: 1_400); // as restated by Law №2590-XIმს-Xმპ, from 1 June 2024
    $this->assertTaxed($month(5, false), '309.16', '7%', base: 20_000, tax: 1_400); // as restated by Law №97-Iს, from 1 January 2017
    $this->assertTaxed($month(1, false, 2017), '309.16', '7%', base: 20_000, tax: 1_400);
    expect($month(1, false, 2017)->due->format('Y-m-d'))->toBe('2017-02-15');

    $before = $month(12, false, 2016); // 5% of the activity's income then, a text not recorded here
    expect($before)->toBeInstanceOf(Unresolved::class)
        ->and($before->basis()->ref)->toBe('309.16')
        ->and($before->reason)->toContain('2016-12-31');

    $this->assertTaxed($month(12, true), '98.5', '5%', base: 2_000, tax: 100); // added by Law №4364-XIVმს-Xმპ, from 1 December 2024
    expect($month(11, true))->toBeInstanceOf(Unresolved::class)
        ->and($month(11, true)->basis()->ref)->toBe('98.5')
        ->and($month(11, true)->reason)->toContain('2024-11-30');
});

test('a month whose winnings exceed its stakes is not taxed', function () {
    $outcome = $this->profit(new CloseGamblingMonth(Party::company('hall'), 2026, 5, G::GamingHall, Money::GEL(10_000), Money::GEL(12_000)));

    $this->assertNotTaxable($outcome, '97.9¹');
    expect($outcome->reason)->toContain('Nothing to tax for 2026-05');
});

test('an individual organizer pays income tax, and a non-resident without a PE is unresolved', function () {
    $this->assertNotTaxable($this->profit(new CloseGamblingMonth(Party::person('giorgi'), 2026, 5, G::GamingHall, Money::GEL(10_000), Money::GEL(1_000))), '96');

    $foreign = $this->profit(new CloseGamblingMonth(Party::foreignCompany('bet', 'MT'), 2026, 5, G::OnlineGambling, Money::GEL(10_000), Money::GEL(1_000)));
    expect($foreign)->toBeInstanceOf(Unresolved::class)
        ->and($foreign->basis()->ref)->toBe('97.9¹');
});

test('no other tax is charged on a closed gambling month', function () {
    $report = $this->taxEngine()->process(new CloseGamblingMonth(Party::company('hall'), 2026, 10, G::GamingHall, Money::GEL(1_000), Money::GEL(500)));

    foreach ($report->outcomes as $tax => $outcome) {
        if ($tax !== 'profit') {
            expect($outcome)->toBeInstanceOf(NotTaxable::class, "$tax: $outcome");
        }
    }
    $this->assertTaxed($report->for('profit'), '98.6', '20%', tax: 100);
});

test('a gaming hall has no foreign players part', function () {
    new CloseGamblingMonth(Party::company('hall'), 2026, 10, G::GamingHall, Money::GEL(1_000), foreignPlayers: true);
})->throws(InvalidArgumentException::class);

test('a gambling months figures cannot be negative, nor its month out of range', function () {
    expect(fn () => new CloseGamblingMonth(Party::company('hall'), 2026, 10, G::GamingHall, Money::GEL(1_000), Money::GEL(-1)))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new CloseGamblingMonth(Party::company('hall'), 2026, 13, G::GamingHall, Money::GEL(1_000)))->toThrow(InvalidArgumentException::class);
});

/* ── The gambling part's other outflows (Art. 97.1, 97.9²) ── */

test('a dividend out of a gaming halls profit is deemed paid first and is not taxed again', function () {
    $hall = Party::company('hall', Status::GamblingOrganizer);
    $event = new Pay($hall, $this->owner, K::Dividend, Money::GEL(10_000), $this->today, profitYear: 2026, gamblingPart: G::GamingHall);
    $report = $this->process($event);

    $this->assertNotTaxable($report->for('profit'), '97.9²');
    expect($report->for('profit')->reason)->toContain('a gaming hall')->toContain('97.9¹');
    $this->assertExempt($report->for('income'), '130.9'); // the partner's withholding, as before
});

test('a dividend out of an online totalizators profit is not taxed either', function () {
    $outcome = $this->profit(new Pay(Party::company('tote'), $this->owner, K::Dividend, Money::GEL(1_000), $this->today, gamblingPart: G::OnlineTotalizator));

    $this->assertNotTaxable($outcome, '97.9²');
    expect($outcome->reason)->toContain('97.9, 97.9³');
});

test('a gambling organizers dividend not placed in the gambling part is taxed as any companys', function () {
    $hall = Party::company('hall', Status::GamblingOrganizer);

    $this->assertTaxed($this->profit($this->dividend($hall, $this->owner, 850)), '98¹.1', '15%', base: 1000, tax: 150);
});

test('a cost, a representation cost or a gift in the gambling part is not one of 97.1s objects', function () {
    $hall = Party::company('hall', Status::GamblingOrganizer);
    $cost = $this->profit(new Expense($hall, Money::GEL(5_000), $this->today, ExpenseNature::NotForProfit, gamblingPart: G::GamingHall));
    $meals = $this->profit(new Expense($hall, Money::GEL(5_000), $this->today, ExpenseNature::Representation, gamblingPart: G::OnlineGambling));
    $gift = $this->profit(new Gift($hall, Party::foreignCompany('gmbh', 'DE'), Money::GEL(850), $this->today, gamblingPart: G::GamingHall));

    $this->assertNotTaxable($cost, '97.1');
    $this->assertNotTaxable($meals, '97.1');
    $this->assertNotTaxable($gift, '97.1');
    expect($cost->reason)->toContain('A cost')->toContain('stakes less winnings')
        ->and($meals->reason)->toContain('A representation cost')->toContain('online gambling')
        ->and($gift->reason)->toContain('A free supply');
});

test('a deal off the market price or a shortage in the gambling part is not one of 97.1s objects', function () {
    $hall = Party::company('hall', Status::GamblingOrganizer);
    $deal = $this->profit(new NonMarketDeal($hall, Party::person('brother'), Money::GEL(600), Money::GEL(1000), $this->today, gamblingPart: G::GamingHall));
    $shortage = $this->profit(new SelfSupply($hall, Money::GEL(850), $this->today, SelfSupplyReason::Shortage, gamblingPart: G::OnlineTotalizator));

    $this->assertNotTaxable($deal, '97.1');
    $this->assertNotTaxable($shortage, '97.1');
    expect($deal->reason)->toContain('98¹.4')->toContain('a gaming hall')->toContain('97.9¹')
        ->and($shortage->reason)->toContain('98³.2')->toContain('an online totalizator')->toContain('97.9, 97.9³');
});

test('a deal at market or a self supply other than a shortage is answered as before, whatever the gambling part', function () {
    $hall = Party::company('hall', Status::GamblingOrganizer);
    $fair = $this->profit(new NonMarketDeal($hall, Party::person('brother'), Money::GEL(1000), Money::GEL(1000), $this->today, gamblingPart: G::GamingHall));
    $staff = $this->profit(new SelfSupply($hall, Money::GEL(850), $this->today, SelfSupplyReason::EmployeePersonalUse, gamblingPart: G::GamingHall));

    $this->assertNotTaxable($fair, '98¹.4');
    expect($staff->reason)->not->toContain('gaming hall');
});

test('the same company outside the gambling part pays on its costs and gifts', function () {
    $hall = Party::company('hall', Status::GamblingOrganizer);

    $this->assertTaxed($this->profit(new Expense($hall, Money::GEL(850), $this->today, ExpenseNature::NotForProfit)), '98².1.ბ', '15%', base: 1000);
    $this->assertTaxed($this->profit(new Gift($hall, Party::foreignCompany('gmbh', 'DE'), Money::GEL(850), $this->today)), '98³', '15%', base: 1000);
    $this->assertTaxed($this->profit(new NonMarketDeal($hall, Party::person('brother'), Money::GEL(600), Money::GEL(1000), $this->today)), '98¹.4', '15%', base: 400 / 0.85);
    $this->assertTaxed($this->profit(new SelfSupply($hall, Money::GEL(850), $this->today, SelfSupplyReason::Shortage)), '98³', '15%', base: 1000);
});

test('an organization or a georgian pe in the gambling part is unresolved, as only 97.1 sets it aside', function () {
    $club = new Party('club', PartyKind::Organization);
    $branch = new Party('branch', PartyKind::Company, Residency::NonResident, 'MT', hasGeorgianPE: true);

    $byClub = $this->profit(new Expense($club, Money::GEL(1_000), $this->today, ExpenseNature::NotForProfit, gamblingPart: G::GamingHall));
    $byBranch = $this->profit(new Pay($branch, $this->owner, K::Dividend, Money::GEL(1_000), $this->today, gamblingPart: G::OnlineGambling));

    expect($byClub)->toBeInstanceOf(Unresolved::class)
        ->and($byClub->basis()->ref)->toBe('97.1')
        ->and($byClub->reason)->toContain('97.2')
        ->and($byBranch)->toBeInstanceOf(Unresolved::class)
        ->and($byBranch->reason)->toContain('97.3');
});

test('a payment other than a dividend ignores the gambling part', function () {
    $hall = Party::company('hall', Status::GamblingOrganizer);
    $outcome = $this->profit(new Pay($hall, $this->owner, K::Salary, Money::GEL(1_000), $this->today, gamblingPart: G::GamingHall));

    $this->assertNotTaxable($outcome, '97.1');
    expect($outcome->reason)->toContain('ordinary business payment');
});

/* ── A non-resident's rent from non-agents: the year (Art. 97.11, 98.1) ── */

test('a non resident company paid rent by non agents pays fifteen percent of the years net income', function () {
    $owner = Party::foreignCompany('gmbh', 'DE');
    $outcome = $this->profit(new CloseNonResidentYear($owner, 2026, NR::Rent, Money::GEL(24_000), Money::GEL(4_000)));

    $this->assertTaxed($outcome, '98.1', '15%', base: 20_000, tax: 3_000); // 97.11; not grossed up: 97.10 is for 97.1–3
    expect($outcome->collection)->toBe(Collection::AnnualDeclaration)
        ->and($outcome->due->format('Y-m-d'))->toBe('2027-04-01') // 153.1.გ
        ->and($outcome->taxpayer)->toBe($owner)
        ->and($outcome->turnover())->toBeNull()
        ->and(implode(' ', $outcome->notes))->toContain('(97.11)')->toContain('153.1.გ');
});

test('a non resident companys rent year sets earlier losses against the profit', function () {
    $owner = Party::foreignCompany('gmbh', 'DE');

    $partly = $this->profit(new CloseNonResidentYear($owner, 2026, NR::Rent, Money::GEL(10_000), Money::GEL(2_000), lossesCarried: Money::GEL(3_000)));
    $this->assertTaxed($partly, '98.1', '15%', base: 5_000, tax: 750);
    expect(implode(' ', $partly->notes))->toContain('3000.00 GEL (121.4)');

    $wholly = $this->profit(new CloseNonResidentYear($owner, 2026, NR::Rent, Money::GEL(10_000), Money::GEL(2_000), lossesCarried: Money::GEL(9_000)));
    $this->assertNotTaxable($wholly, '121.4');
    expect($wholly->reason)->toContain('1000.00 GEL still carried');
});

test('a non resident companys loss year is not taxed and is carried forward', function () {
    $outcome = $this->profit(new CloseNonResidentYear(Party::foreignCompany('gmbh', 'DE'), 2026, NR::Rent, Money::GEL(5_000), Money::GEL(6_500)));

    $this->assertNotTaxable($outcome, '121.4');
    expect($outcome->reason)->toContain('excess of 1500.00 GEL')->toContain('Losses carried into 2027: 1500.00 GEL');
});

test('only a non resident enterprise without a georgian pe is taxed on its rent year', function () {
    $withPe = new Party('branch', PartyKind::Company, Residency::NonResident, 'DE', hasGeorgianPE: true);
    $foundation = new Party('fund', PartyKind::Organization, Residency::NonResident, 'DE');
    $year = fn (Party $p) => $this->profit(new CloseNonResidentYear($p, 2026, NR::Rent, Money::GEL(1_000), Money::GEL(0)));

    $this->assertNotTaxable($year($this->company), '97.11');
    $this->assertNotTaxable($year($withPe), '97.11');
    $this->assertNotTaxable($year($foundation), '97.11');
    $this->assertNotTaxable($year(Party::foreigner('john', 'US')), '97.11');
    expect($year(Party::foreigner('john', 'US'))->reason)->toContain('134.1.დ¹');
});

test('no other tax is charged on a non resident companys rent year', function () {
    $report = $this->taxEngine()->process(new CloseNonResidentYear(Party::foreignCompany('gmbh', 'DE'), 2026, NR::Rent, Money::GEL(1_000), Money::GEL(0)));

    expect($report->outcomes->keys()->all())->toContain('vat', 'income', 'excise', 'import', 'property');
    foreach ($report->outcomes as $tax => $outcome) {
        if ($tax !== 'profit') {
            expect($outcome)->toBeInstanceOf(NotTaxable::class, "$tax: $outcome");
        }
    }
    $this->assertTaxed($report->for('profit'), '98.1', '15%', tax: 150);
});

test('rent paid to a non resident company is declared on the year when the payer is not a tax agent', function () {
    $owner = Party::foreignCompany('gmbh', 'DE');
    $report = $this->process(new Pay(Party::person('tenant'), $owner, K::Rent, Money::GEL(1_000), $this->today));

    $this->assertNotTaxable($report->for('profit'), '97.11');
    $this->assertNotTaxable($report->for('income'), '97.11'); // not 134.1.ე: 97.4 sets 97.11 aside
    expect($report->for('profit')->reason)->toContain('CloseNonResidentYear');

    $byAgent = $this->process(new Pay($this->company, $owner, K::ResidentialRent, Money::GEL(1_000), $this->today));
    $this->assertNotTaxable($byAgent->for('profit'), '97.4');
    expect($byAgent->for('income'))->toBeInstanceOf(\Mchekhashvili\TaxLegislation\Engine\Outcome\Taxable::class)
        ->and($byAgent->for('income')->basis()->ref)->toBe('134.1.ე')
        ->and($byAgent->for('income')->collection)->toBe(Collection::WithheldAtSource);
});

test('a rent years figures cannot be negative', function () {
    new CloseNonResidentYear(Party::foreignCompany('gmbh', 'DE'), 2026, NR::Rent, Money::GEL(1_000), Money::GEL(0), lossesCarried: Money::GEL(-1));
})->throws(InvalidArgumentException::class);

/* ── A non-resident's property sales: the year (Art. 97.5–6, 98.1) ── */

test('a non resident company selling property pays fifteen percent of the years net income', function () {
    $owner = Party::foreignCompany('gmbh', 'DE');
    $outcome = $this->profit(new CloseNonResidentYear($owner, 2026, NR::PropertySales, Money::GEL(500_000), Money::GEL(380_000)));

    $this->assertTaxed($outcome, '98.1', '15%', base: 120_000, tax: 18_000); // 97.5; not grossed up: 97.10 is for 97.1–3
    expect($outcome->collection)->toBe(Collection::AnnualDeclaration)
        ->and($outcome->due->format('Y-m-d'))->toBe('2027-04-01') // 153.1.გ
        ->and($outcome->taxpayer)->toBe($owner)
        ->and($outcome->turnover())->toBeNull()
        ->and(implode(' ', $outcome->notes))->toContain('(97.5)')->not->toContain('97.11');
});

test('a non resident companys property sales year sets losses against the profit and carries a loss', function () {
    $owner = Party::foreignCompany('gmbh', 'DE');

    $partly = $this->profit(new CloseNonResidentYear($owner, 2026, NR::PropertySales, Money::GEL(50_000), Money::GEL(30_000), lossesCarried: Money::GEL(5_000)));
    $this->assertTaxed($partly, '98.1', '15%', base: 15_000, tax: 2_250);

    $loss = $this->profit(new CloseNonResidentYear($owner, 2026, NR::PropertySales, Money::GEL(50_000), Money::GEL(60_000), lossesCarried: Money::GEL(5_000)));
    $this->assertNotTaxable($loss, '121.4');
    expect($loss->reason)->toContain('(97.5)')->toContain('Losses carried into 2027: 15000.00 GEL');
});

test('only a non resident enterprise without a georgian pe is taxed on its property sales year', function () {
    $withPe = new Party('branch', PartyKind::Company, Residency::NonResident, 'DE', hasGeorgianPE: true);
    $foundation = new Party('fund', PartyKind::Organization, Residency::NonResident, 'DE');
    $year = fn (Party $p) => $this->profit(new CloseNonResidentYear($p, 2026, NR::PropertySales, Money::GEL(1_000), Money::GEL(0)));

    $this->assertNotTaxable($year($this->company), '97.5');
    $this->assertNotTaxable($year($withPe), '97.5');
    $this->assertNotTaxable($year($foundation), '97.5');
    $this->assertNotTaxable($year(Party::foreigner('john', 'US')), '97.5');
    expect($year(Party::foreigner('john', 'US'))->reason)->toContain('80.4');
});

test('no other tax is charged on a non resident companys property sales year', function () {
    $report = $this->taxEngine()->process(new CloseNonResidentYear(Party::foreignCompany('gmbh', 'DE'), 2026, NR::PropertySales, Money::GEL(1_000), Money::GEL(0)));

    foreach ($report->outcomes as $tax => $outcome) {
        if ($tax !== 'profit') {
            expect($outcome)->toBeInstanceOf(NotTaxable::class, "$tax: $outcome");
        }
    }
    $this->assertTaxed($report->for('profit'), '98.1', '15%', tax: 150);
});

test('a non resident company selling georgian property is not withheld but declares on the year', function () {
    $seller = Party::foreignCompany('gmbh', 'DE');
    $office = new Asset(AssetType::RealEstate, new DateTimeImmutable('2020-01-01'), Money::GEL(300_000), usedInBusiness: true);
    $shares = new Asset(AssetType::Shares, new DateTimeImmutable('2020-01-01'), Money::GEL(100_000));

    foreach ([[$office, $this->company], [$office, Party::person('buyer')], [$shares, $this->company]] as [$asset, $buyer]) {
        $report = $this->process(new Sell($seller, $buyer, $asset, Money::GEL(400_000), $this->today));

        $this->assertNotTaxable($report->for('income'), '97.5'); // 97.4: not 134.1.ე
        $this->assertNotTaxable($report->for('profit'), '97.5');
        expect($report->for('profit')->reason)->toContain('CloseNonResidentYear')->toContain('PropertySales');
    }
});

test('a non resident organization or individual selling property is taxed as before', function () {
    $office = new Asset(AssetType::RealEstate, new DateTimeImmutable('2020-01-01'), Money::GEL(300_000));
    $foundation = new Party('fund', PartyKind::Organization, Residency::NonResident, 'DE');

    $byFoundation = $this->process(new Sell($foundation, $this->company, $office, Money::GEL(400_000), $this->today));
    expect($byFoundation->for('income')->basis()->ref)->toBe('134.1.ე'); // 97.5 names a საწარმო
    $this->assertNotTaxable($byFoundation->for('profit'), '97.4');

    $recent = new Asset(AssetType::RealEstate, new DateTimeImmutable('2026-01-01'), Money::GEL(300_000)); // not held 2 years (82.1.ვ.გ)
    $byPerson = $this->process(new Sell(Party::foreigner('john', 'US'), $this->company, $recent, Money::GEL(400_000), $this->today));
    expect($byPerson->for('income')->basis()->ref)->toBe('80.4');
});

test('a non resident companys securities sold through a broker are left as they were', function () {
    $shares = new Asset(AssetType::Shares, new DateTimeImmutable('2020-01-01'), Money::GEL(100_000));
    $sale = new Sell(Party::foreignCompany('gmbh', 'DE'), $this->company, $shares, Money::GEL(150_000), $this->today, broker: Party::company('broker'));

    $report = $this->process($sale);

    expect($report->for('income')->basis()->ref)->toBe('134.1.ე')
        ->and($report->for('profit')->basis()->ref)->toBe('97.4');
});

/* ── Scope ── */

test('income received is not taxed until distributed', function () {
    $this->assertNotTaxable($this->profit(new Pay($this->owner, $this->company, K::ServiceFee, Money::GEL(1000), $this->today)), '97.1');
});

test('foreign companys income is left to withholding', function () {
    $this->assertNotTaxable($this->profit(new Pay($this->company, Party::foreignCompany('gmbh', 'DE'), K::ServiceFee, Money::GEL(1000), $this->today)), '97.4');
});

test('every profit rule cites an article', function () {
    foreach (glob(dirname(__DIR__, 2) . '/src/ProfitTax/Rule/*.php') as $file) {
        $class = 'GeorgianTax\\ProfitTax\\Rule\\' . basename($file, '.php');
        $reflection = new ReflectionClass($class);

        if (!$reflection->isInterface()) {
            $this->assertNotEmpty($reflection->getAttributes(Article::class), "$class has no #[Article].");
        }
    }
});
