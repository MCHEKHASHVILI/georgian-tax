<?php

declare(strict_types=1);

use GeorgianTax\Database\Seeders\GeorgiaLegislationSeeder;
use GeorgianTax\Domain\Event\Pay;
use GeorgianTax\Domain\Income\IncomeKind;
use GeorgianTax\Domain\Party\Party;
use GeorgianTax\Domain\Party\Status;
use GeorgianTax\Facades\GeorgianTax;
use GeorgianTax\Vat\Vat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mchekhashvili\TaxLegislation\Legislation\Models\LegalAct;
use Mchekhashvili\TaxLegislation\Legislation\Models\TableEntry;
use Mchekhashvili\TaxLegislation\Legislation\Models\TaxRate;
use Mchekhashvili\TaxLegislation\Legislation\Models\TaxType;
use Mchekhashvili\TaxLegislation\Legislation\Models\Threshold;
use Mchekhashvili\TaxLegislation\Legislation\TaxLevel;
use Mchekhashvili\TaxLegislation\Rates\ConfigRateTable;
use Mchekhashvili\TaxLegislation\Rates\CountryTables;
use Mchekhashvili\TaxLegislation\Rates\EloquentRateTable;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed(GeorgiaLegislationSeeder::class));

it('records the Tax Code and the acts around it', function () {
    $code = LegalAct::query()->ofCountry('GE')->where('number', '3591-IIს')->sole();

    expect($code->effective_on->format('Y-m-d'))->toBe('2011-01-01')
        ->and($code->amendments->pluck('number')->sort()->values()->all())->toBe(['1114-IVმს-XIმპ', '1191-VIIრს-Xმპ', '134-Iმს-XIმპ', '1904/5-VIმს-XIმპ', '1975-VIმს-XIმპ', '2590-XIმს-Xმპ', '2768-XIმს-Xმპ', '3902-XIIIმს-Xმპ', '4022-XIIIმს-Xმპ', '4203-XIVმს-Xმპ', '4364-XIVმს-Xმპ', '6942', '97-Iს'])
        ->and($code->citation())->toBe('Tax Code of Georgia №3591-IIს of 17.09.2010')
        ->and(LegalAct::query()->ofCountry('GE')->count())->toBe(16);

    // №3903-XIIIმს-Xმპ amended №2590-XIმს-Xმპ before it took effect.
    $law2590 = LegalAct::query()->ofCountry('GE')->where('number', '2590-XIმს-Xმპ')->sole();
    expect($law2590->amendments->pluck('number')->all())->toBe(['3903-XIIIმს-Xმპ'])
        ->and($law2590->effective_on->format('Y-m-d'))->toBe('2024-06-01');
});

it('starts the gambling rates on the days their laws took effect, naming each law', function () {
    $profit = TaxType::query()->where('code', 'profit')->sole();
    $income = TaxType::query()->where('code', 'income')->sole();
    $law = fn (string $number) => LegalAct::query()->ofCountry('GE')->where('number', $number)->sole();

    expect($law('134-Iმს-XIმპ')->effective_on->format('Y-m-d'))->toBe('2025-01-01')
        ->and($law('134-Iმს-XIმპ')->adopted_on->format('Y-m-d'))->toBe('2024-12-13')
        ->and($law('3902-XIIIმს-Xმპ')->effective_on->format('Y-m-d'))->toBe('2024-01-01')
        ->and($law('3902-XIIIმს-Xმპ')->amends->number)->toBe('3591-IIს')
        ->and($law('4364-XIVმს-Xმპ')->effective_on->format('Y-m-d'))->toBe('2024-12-01')
        ->and($law('4364-XIVმს-Xმპ')->adopted_on->format('Y-m-d'))->toBe('2024-06-27')
        ->and($law('1975-VIმს-XIმპ')->effective_on->format('Y-m-d'))->toBe('2027-02-01')
        ->and($law('1975-VIმს-XIმპ')->published_on->format('Y-m-d'))->toBe('2026-12-16')
        ->and($law('1975-VIმს-XIმპ')->url)->toBe('https://matsne.gov.ge/ka/document/view/7068776')
        ->and($law('1975-VIმს-XIმპ')->notes)->toContain('309.148')
        ->and($law('1975-VIმს-XIმპ')->amends->number)->toBe('3591-IIს')
        ->and($law('1904/5-VIმს-XIმპ')->effective_on->format('Y-m-d'))->toBe('2026-10-30')
        ->and($law('1904/5-VIმს-XIმპ')->adopted_on->format('Y-m-d'))->toBe('2026-10-28')
        ->and($law('1904/5-VIმს-XIმპ')->url)->toBe('https://matsne.gov.ge/ka/document/view/7030851')
        ->and($law('1904/5-VIმს-XIმპ')->amends->number)->toBe('3591-IIს');

    // [tax, article, [first day => [percent, law]], the day before]
    $histories = [
        [$profit, '98.6', ['2025-01-01' => [20.0, '134-Iმს-XIმპ']], '2024-12-31'],
        [$income, '81.3¹', ['2024-01-01' => [15.0, '3902-XIIIმს-Xმპ'], '2024-06-01' => [15.0, '2590-XIმს-Xმპ'], '2025-01-01' => [20.0, '134-Iმს-XIმპ']], '2023-12-31'],
        [$profit, '309.16', ['2017-01-01' => [7.0, '97-Iს'], '2024-06-01' => [7.0, '2590-XIმს-Xმპ']], '2016-12-31'],
        [$profit, '98.3', ['2022-01-01' => [10.0, '1191-VIIრს-Xმპ']], '2021-12-31'],
        [$profit, '98.5', ['2024-12-01' => [5.0, '4364-XIVმს-Xმპ']], '2024-11-30'],
        [$income, '81.3³', ['2024-12-01' => [5.0, '4364-XIVმს-Xმპ']], '2024-11-30'],
        [$profit, '23².4', ['2027-02-01' => [5.0, '1975-VIმს-XIმპ']], '2027-01-31'],
        [$income, '81.3⁴', ['2026-10-30' => [20.0, '1904/5-VIმს-XIმპ']], '2026-10-29'],
    ];

    foreach ($histories as [$tax, $article, $values, $dayBefore]) {
        $rows = TaxRate::query()->historyOf($tax, $article)->get()->sortBy('effective_from')->values();

        expect($rows)->toHaveCount(count($values), "Art. $article")
            ->and($tax->rateOn($article, $dayBefore))->toBeNull("Art. $article");

        foreach (array_keys($values) as $i => $from) {
            [$percent, $number] = $values[$from];
            expect($rows[$i]->effective_from->format('Y-m-d'))->toBe($from, "Art. $article")
                ->and($rows[$i]->legal_act_id)->toBe($law($number)->id, "Art. $article from $from")
                ->and($tax->rateOn($article, $from)->percent)->toBe($percent, "Art. $article on $from");
        }
    }

    // №3902-XIIIმს-Xმპ deleted 98.3 from 1 January 2024.
    $rate983 = TaxRate::query()->historyOf($profit, '98.3')->sole();
    expect($rate983->effective_until->format('Y-m-d'))->toBe('2024-01-01')
        ->and($rate983->repealedBy->number)->toBe('3902-XIIIმს-Xმპ')
        ->and($profit->rateOn('98.3', '2024-01-01'))->toBeNull()
        ->and($law('1191-VIIრს-Xმპ')->effective_on->format('Y-m-d'))->toBe('2022-01-01')
        ->and($law('1191-VIIრს-Xმპ')->url)->toBe('https://matsne.gov.ge/ka/document/view/5316817')
        ->and($law('97-Iს')->effective_on->format('Y-m-d'))->toBe('2017-01-01')
        ->and($law('97-Iს')->url)->toBe('https://matsne.gov.ge/ka/document/view/3494417');

    // The rest stay open-ended, under the Code.
    expect(TaxRate::query()->historyOf($income, '81.3²')->sole()->effective_from)->toBeNull();
});

it('records the six taxes of Art. 6 for Georgia', function () {
    $taxes = TaxType::query()->ofCountry('GE')->current()->get()->keyBy('code');

    expect($taxes->keys()->sort()->values()->all())->toBe(['excise', 'import', 'income', 'profit', 'property', 'vat'])
        ->and($taxes['property']->level)->toBe(TaxLevel::Local)
        ->and($taxes['vat']->engine)->toBe(Vat::class)
        ->and($taxes['vat']->nameIn('ka'))->toBe('დამატებული ღირებულების გადასახადი (დღგ)')
        ->and($taxes['vat']->legal_basis)->toBe('Art. 6.5.გ');
});

it('loads every rate the package file has, under its tax', function () {
    $file = require __DIR__ . '/../../resources/law/rates.php';

    expect(TaxRate::query()->whereNotNull('percent')->count())->toBe(array_sum(array_map(fn (array $h) => count(array_filter($h, fn ($p) => $p !== null)), $file))) // a null repeals
        ->and(TaxType::query()->where('code', 'vat')->sole()->rateOn('166', '2026-10-30')->percent)->toBe(18.0)
        ->and(TaxType::query()->where('code', 'profit')->sole()->rateOn('98.1', '2026-10-30')->percent)->toBe(15.0)
        ->and(TaxType::query()->where('code', 'profit')->sole()->rateOn('309.16', '2026-10-30')->percent)->toBe(7.0) // a transitional rate, but profit tax's
        ->and((string) TaxType::query()->where('code', 'property')->sole()->rateOn('204.2.ა', '2026-10-30')->amount)->toBe('0.24 GEL');
});

it('gives the engine the same rates from the database as from the file', function () {
    $file = ConfigRateTable::standard(__DIR__ . '/../../resources/law/rates.php');
    $db = new EloquentRateTable('GE');
    $day = new DateTimeImmutable('2026-10-30');

    foreach (require __DIR__ . '/../../resources/law/rates.php' as $article => $history) {
        $in = array_filter($history, fn ($p) => $p !== null);
        $on = end($history) === null
            ? new DateTimeImmutable(max(array_keys($in))) // 98.3: on its last day in force
            : max($day, new DateTimeImmutable(max(array_keys($in)))); // 23².4 begins in 2027

        expect($db->rate((string) $article, $on)->percent)->toBe($file->rate((string) $article, $on)->percent, "Art. $article");

        foreach (array_keys(array_diff_key($history, $in)) as $repealed) { // 98.3, deleted from 2024
            expect(fn () => $db->rate((string) $article, new DateTimeImmutable($repealed)))->toThrow(OutOfBoundsException::class)
                ->and(fn () => $file->rate((string) $article, new DateTimeImmutable($repealed)))->toThrow(OutOfBoundsException::class);
        }
    }
});

it('loads the excise, import and land tables', function () {
    $excise = TaxType::query()->where('code', 'excise')->sole()->tableOn('excise.188.1', '2026-10-30')->keyBy('key');
    $import = TaxType::query()->where('code', 'import')->sole();

    expect($excise['2710 12']->values['rate'])->toBe(500)
        ->and($import->tableOn('import.197.1', '2026-10-30'))->toHaveCount(176)
        ->and($import->tableOn('import.197.2', '2026-10-30'))->toHaveCount(37)
        ->and(TableEntry::query()->inTable('property.204.1.arable')->where('key', 'marneuli')->sole()->values['gel_per_ha'])->toBe(100);

    $caps = TaxType::query()->where('code', 'property')->sole()->tableOn('property.caps', '2026-10-30')->keyBy('key');

    expect($caps->keys()->sort()->values()->all())->toBe(['202.1', '202.3', '202.3¹', '202.5', '204.1.დ', '204.2.ბ'])
        ->and($caps['202.5']->values)->toMatchArray(['min' => 0.8, 'max' => 1])
        ->and($caps['202.5']->article)->toBe('202.5');
});

it('dates the tobacco rates from 15 July 2020, by Laws №2768, №4022, №134 and №1114, naming each law', function () {
    $excise = TaxType::query()->where('code', 'excise')->sole();
    $rows = fn (string $key) => TableEntry::query()->whereBelongsTo($excise)->inTable('excise.188.1.tobacco')->where('key', $key)
        ->orderBy('effective_from')->with('legalAct')->get()
        ->map(fn (TableEntry $e) => [$e->effective_from?->format('Y-m-d'), $e->effective_until?->format('Y-m-d'), $e->values['rate'], $e->values['percent'], $e->legalAct->number, $e->article])->all();

    expect($rows('cigarettes'))->toBe([
        ['2020-07-15', '2025-01-01', 1.7, 30, '3591-IIს', '188.1¹.ა'],
        ['2025-01-01', '2026-01-01', 1.9, 30, '134-Iმს-XIმპ', '188.1¹.ა'],
        ['2026-01-01', null, 2.75, 20, '1114-IVმს-XIმპ', '188.1¹.ა'],
    ])->and($rows('heated'))->toBe([
        ['2024-01-01', '2025-01-01', 1.7, 30, '3591-IIს', '188.1¹.ბ'],
        ['2025-01-01', '2026-01-01', 1.85, 30, '134-Iმს-XIმპ', '188.1¹.ბ'],
        ['2026-01-01', null, 2.7, 20, '1114-IVმს-XIმპ', '188.1¹.ბ'],
    ])->and($rows('heated_2403'))->toBe([
        ['2020-07-15', '2024-01-26', 1.7, 30, '3591-IIს', '188.1¹.ბ'],
    ])->and($rows('cigarillos'))->toBe([
        ['2020-07-15', '2023-04-18', 2.2, 0, '3591-IIს', '188.1¹.გ'],
        ['2023-04-18', '2025-01-01', 2.2, 30, '2768-XIმს-Xმპ', '188.1¹.გ'],
        ['2025-01-01', null, 2.4, 30, '134-Iმს-XIმპ', '188.1¹.გ'],
    ])
        ->and($rows('local_quota'))->toBe([['2026-01-01', null, 1.3, 15, '1114-IVმს-XIმპ', '188.1¹.ა¹']]);

    $law = LegalAct::query()->ofCountry('GE')->where('number', '1114-IVმს-XIმპ')->sole();
    expect($law->effective_on->format('Y-m-d'))->toBe('2026-01-01')
        ->and($law->adopted_on->format('Y-m-d'))->toBe('2025-11-26');

    $restated = LegalAct::query()->ofCountry('GE')->where('number', '4203-XIVმს-Xმპ')->sole();
    expect($restated->effective_on->format('Y-m-d'))->toBe('2024-06-13')
        ->and($restated->adopted_on->format('Y-m-d'))->toBe('2024-05-29')
        ->and($restated->notes)->toContain('cigarettes 1.7');

    $heated = TableEntry::query()->inTable('excise.188.1.tobacco')->where('key', 'heated_2403')->with('repealedBy')->sole();
    expect($heated->repealedBy->number)->toBe('4022-XIIIმს-Xმპ');

    $added = LegalAct::query()->ofCountry('GE')->where('number', '2768-XIმს-Xმპ')->sole();
    expect($added->effective_on->format('Y-m-d'))->toBe('2023-04-18')
        ->and($added->adopted_on->format('Y-m-d'))->toBe('2023-04-05')
        ->and($added->notes)->toContain('188.1¹.გ');

    $renumbered = LegalAct::query()->ofCountry('GE')->where('number', '4022-XIIIმს-Xმპ')->sole();
    expect($renumbered->effective_on->format('Y-m-d'))->toBe('2024-01-26')
        ->and($renumbered->published_on->format('Y-m-d'))->toBe('2023-12-28')
        ->and($renumbered->notes)->toContain('2404 11 000 00');
});

it('dates the 188.1 table\'s tobacco rows from 15 July 2020, by Laws №2768, №4022, №4203 and №134, naming each law', function () {
    $excise = TaxType::query()->where('code', 'excise')->sole();
    $rows = fn (string $key) => TableEntry::query()->whereBelongsTo($excise)->inTable('excise.188.1')->where('key', $key)
        ->orderBy('effective_from')->with('legalAct')->get()
        ->map(fn (TableEntry $e) => [$e->effective_from?->format('Y-m-d'), $e->effective_until?->format('Y-m-d'), (float) $e->values['rate'], $e->values['unit'], $e->legalAct->number])->all();

    foreach (['2401', '2403'] as $key) {
        expect($rows($key))->toBe([
            ['2020-07-15', '2024-06-13', 60.0, 'kg', '3591-IIს'],
            ['2024-06-13', null, 30.0, 'kg', '4203-XIVმს-Xმპ'],
        ], $key);
    }
    expect($rows('2402 10 000 01'))->toBe([
        ['2020-07-15', '2025-01-01', 1.9, 'stick', '3591-IIს'],
        ['2025-01-01', null, 2.1, 'stick', '134-Iმს-XIმპ'],
    ]);
    foreach (['2404 12', '2404 19 900'] as $key) {
        expect($rows($key))->toBe([
            ['2024-01-26', '2025-01-01', 1.0, 'ml', '4022-XIIIმს-Xმპ'],
            ['2025-01-01', null, 1.2, 'ml', '134-Iმს-XIმპ'],
        ], $key);
    }
    expect($rows('3824 90 980 01'))->toBe([
        ['2020-07-15', '2023-04-18', 0.2, 'ml', '3591-IIს'],
        ['2023-04-18', '2024-01-26', 1.0, 'ml', '2768-XIმს-Xმპ'],
    ]);

    // Rows without a history stay open-ended under the Code.
    expect($rows('2710 12'))->toBe([[null, null, 500.0, 't', '3591-IIს']]);
});

it('records the periods the engine counts, by tax', function () {
    $periods = fn (string $tax, string $table) => TaxType::query()->where('code', $tax)->sole()->tableOn($table, '2026-10-30')->keyBy('key');

    expect($periods('income', 'income.periods')->keys()->sort()->values()->all())->toBe(['82.1.ვ.ა', '82.1.ვ.ბ', '82.1.ვ.გ', '82.1.ვ.გ.note'])
        ->and($periods('income', 'income.periods')['82.1.ვ.ბ']->values)->toMatchArray(['length' => 6, 'unit' => 'months'])
        ->and($periods('income', 'income.periods')['82.1.ვ.გ.note']->article)->toBe('82.1.ვ.გ')
        ->and($periods('excise', 'excise.periods')['189.8']->values)->toMatchArray(['length' => 180, 'unit' => 'days'])
        ->and($periods('import', 'import.periods')['198.3']->values)->toMatchArray(['length' => 180, 'unit' => 'days'])
        ->and($periods('property', 'property.periods')['205.10¹']->values)->toMatchArray(['length' => 15, 'unit' => 'days']);
});

it('records the thresholds the engine draws lines at', function () {
    $vat = TaxType::query()->where('code', 'vat')->sole()->thresholdOn('registration', '2026-10-30');

    expect((string) $vat->amount)->toBe('100000.00 GEL')
        ->and($vat->article)->toBe('165.1')
        ->and(Threshold::query()->count())->toBe(count(array_merge(...array_values(require __DIR__ . '/../../resources/law/thresholds.php'))));

    // 82.1.ძ²'s prize fund begins with Law №1904/5-VIმს-XIმპ, under it; the other first values stay open.
    $income = TaxType::query()->where('code', 'income')->sole();
    $fund = $income->thresholdOn('tournament_prize_fund', '2026-10-30');

    expect((string) $fund->amount)->toBe('3000000.00 GEL')
        ->and($fund->article)->toBe('82.1.ძ²')
        ->and($fund->legalAct->number)->toBe('1904/5-VIმს-XIმპ')
        ->and($income->thresholdOn('tournament_prize_fund', '2026-10-29'))->toBeNull()
        ->and($income->thresholdOn('lottery_win', '2011-01-01')?->effective_from)->toBeNull();
});

it('reseeds without duplicating', function () {
    $this->seed(GeorgiaLegislationSeeder::class);

    expect(TaxType::query()->count())->toBe(6)->and(LegalAct::query()->count())->toBe(16)
        ->and(TableEntry::query()->inTable('excise.188.1.tobacco')->count())->toBe(11)
        ->and(TableEntry::query()->inTable('excise.188.1')->whereIn('key', ['2401', '2402 10 000 01', '2403', '2404 12', '2404 19 900', '3824 90 980 01'])->count())->toBe(12);
});

it('runs the engine on rates from the database', function () {
    config()->set('georgian-tax.law.source', 'database');
    app()->forgetScopedInstances();
    $this->refreshEngine();

    expect(app(CountryTables::class)->rates('GE'))->toBeInstanceOf(EloquentRateTable::class);

    $sale = new Pay(Party::company('buyer', Status::VatPayer), Party::company('seller', Status::VatPayer), IncomeKind::GoodsSupply, Mchekhashvili\Money\Money::GEL(1000), new DateTimeImmutable('2026-10-30'));
    expect((string) GeorgianTax::assess($sale)->vatCharged())->toBe('180.00 GEL');

    // An amendment recorded in the database takes effect on its date, no code change needed.
    $vat = TaxType::query()->where('code', 'vat')->sole();
    TaxRate::amend($vat, '166', ['percent' => 20], from: '2027-01-01');

    $later = new Pay(Party::company('buyer', Status::VatPayer), Party::company('seller', Status::VatPayer), IncomeKind::GoodsSupply, Mchekhashvili\Money\Money::GEL(1000), new DateTimeImmutable('2027-02-01'));
    expect((string) GeorgianTax::assess($sale)->vatCharged())->toBe('180.00 GEL')
        ->and((string) GeorgianTax::assess($later)->vatCharged())->toBe('200.00 GEL');
});
