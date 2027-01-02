# georgian-tax

The Tax Code of Georgia as a Laravel package. All six taxes of Art. 6 — income tax, profit tax, VAT, excise, import tax and the local property tax — run as one pipeline of taxes, each tax a pipeline of its own stages and rules.

It is Georgia's law on top of [`mchekhashvili/tax-legislation`](https://github.com/MCHEKHASHVILI/tax-legislation), which provides the country-neutral engine and keeps the law's history: legal acts, tax types, rates, thresholds, exemptions and tables, per country, with the dates they were in force.

Every rule, exemption and source rule carries an `#[Article('134.1.ე')]` attribute, so each answer names the line of the law behind it. `docs/CATALOGUE.md` lists every event the Code defines for each tax.

Requires PHP 8.4 and Laravel 12 or 13. Money is [`mchekhashvili/money`](https://github.com/MCHEKHASHVILI/money): integer tetri, exact arithmetic. Countries are [`mchekhashvili/countries`](https://github.com/MCHEKHASHVILI/countries).

## Install

Until the packages are on Packagist, add their repositories to your app's `composer.json`:

```json
"repositories": [
    { "type": "vcs", "url": "https://github.com/MCHEKHASHVILI/georgian-tax" },
    { "type": "vcs", "url": "https://github.com/MCHEKHASHVILI/tax-legislation" },
    { "type": "vcs", "url": "https://github.com/MCHEKHASHVILI/countries" },
    { "type": "vcs", "url": "https://github.com/MCHEKHASHVILI/money" }
]
```

```
composer require mchekhashvili/money:^1.0@dev mchekhashvili/countries:^1.0@dev mchekhashvili/tax-legislation:^1.0@dev mchekhashvili/georgian-tax:^1.0@dev
php artisan migrate
php artisan db:seed --class="GeorgianTax\Database\Seeders\GeorgiaLegislationSeeder"   # Georgia's law into the history tables
php artisan vendor:publish --tag=georgian-tax-config     # optional
```

The service provider and the `GeorgianTax` facade register themselves. (The `@dev` goes away once the repositories have `v1.0.0` releases.)

## Usage

```php
use GeorgianTax\Facades\GeorgianTax;

$report = GeorgianTax::process(new Pay(
    payer:  Party::company('acme'),
    payee:  Party::foreignCompany('gmbh', 'DE'),
    for:    IncomeKind::ServiceFee,
    amount: Money::GEL(1000),
    on:     new DateTimeImmutable('2026-10-30'),
    place:  Place::abroad('DE'),
));

echo $report->for('income');
// Art. 134.1.ე — Other Georgian-source income of a non-resident: 10% of 1000.00 GEL = 100.00 GEL,
// withheld by acme, due 2026-11-15

echo $report->for('vat');
// Art. 161.1.ა — Reverse charge: 18% of 1000.00 GEL = 180.00 GEL, reverse-charged by acme, due 2026-11-15

$report->netToRecipient();   // 900.00 GEL — VAT is on top, not withheld
$report->outcomes;           // Collection keyed by tax: import, excise, vat, income, profit, property
```

| Call | Does |
|---|---|
| `GeorgianTax::process($event)` | Assesses, records in the year-to-date ledger, stores the report, fires events |
| `GeorgianTax::assess($event)` | A quote: assesses only — nothing recorded, nothing fired |
| `GeorgianTax::queue($event)` | Processes on the queue (`AssessTaxableEvent`) |
| `GeorgianTax::only('vat', 'income')` | The same engine with some taxes |
| `GeorgianTax::ledger()` | Year-to-date totals: `received()`, `paid()`, `turnover()`, `spent()` |

Elsewhere, `app(GeorgianTaxServiceProvider::ENGINE)` is the same engine, Georgia's taxes only. tax-legislation's `Taxes` facade (or a type-hinted `Mchekhashvili\TaxLegislation\Engine\TaxEngine`) runs every registered country's taxes; `Taxes::forCountry('GE')` narrows it to Georgia's.

An imported car goes through three taxes at once:

```php
$report = GeorgianTax::process(new Import(
    importer:     Party::company('autos', Status::VatPayer),
    customsValue: Money::GEL(20_000),
    on:           new DateTimeImmutable('2026-10-30'),
    commodity:    new Commodity('8703 23', engineCc: 2000, yearMade: 2019),
));

echo $report->for('import');  // Art. 197.6 — Passenger car import tax: 2000 cm³ × 0.05 GEL = 135.00 GEL
                              //   (100 GEL for the engine, plus 5% of it for each of 7 years in use)
echo $report->for('excise');  // Art. 188.13 — Passenger car: 2000 cm³ × 4.50 GEL = 9000.00 GEL
echo $report->for('vat');     // Art. 165².2.ა — VAT on import: 18% of 29135.00 GEL = 5244.30 GEL
                              //   (customs value plus import tax and excise)
```

The same car admitted temporarily — a different customs procedure (8.48) — pays 3% of that import tax for each full or partial calendar month it stays, at most all of it (197.4–5); VAT and excise are charged on import only:

```php
$report = GeorgianTax::process(new TemporaryAdmission(
    goods: new Import(Party::company('autos', Status::VatPayer), Money::GEL(20_000), new DateTimeImmutable('2026-10-30'),
        commodity: new Commodity('8703 23', engineCc: 2000, yearMade: 2019)),
    until: new DateTimeImmutable('2026-12-15'),   // the day the procedure ended
));

echo $report->for('import');  // Art. 197.4 — Import tax on temporary admission: 3 month × 4.05 GEL = 12.15 GEL, paid by autos, due 2026-11-15
                              //   (October, November and December; each month due by the 15th of the next)
```

Property tax looks at holdings, one per item per year:

```php
GeorgianTax::process(new OwnProperty(Party::company('acme'), new PropertyItem(PropertyKind::Building, Money::GEL(100_000), acquiredYear: 1998), 2026));
// Art. 202.1 — Company property: 1% of 300000.00 GEL = 3000.00 GEL, paid by acme, due 2027-04-01
// (bought before 2000, so the book value is revalued ×3)
```

## In your Laravel app

**Database.** georgian-tax's migration creates the ledger tables, prefixed `georgian_tax_`; reports and the law's history live in tax-legislation's tables:

| Table | Holds |
|---|---|
| `income_entries` | Income per recipient and payer — the gift, heir, small-business and allowance thresholds read it |
| `turnover_entries` | Turnover per party and tax — VAT's rolling 12 months |
| `spending_entries` | Company spending by category — charity and representation limits |
| `company_years` | Revenue, costs, net profit and founding year — fill it from your accounting with `EloquentBooks::close()`, or bind your own `CompanyBooks` |
| (tax-legislation) `tax_assessments`, `tax_assessment_outcomes` | Every report: the country whose law assessed it, each tax's outcome, article, base, rate, amount, who pays and when |

`CompanyBooks::costs()` (added 2026-11-22) gives a year's costs for 98⁴.2: when last year's costs exceeded its revenue, the representation limit is 1% of the costs. Your own `CompanyBooks` needs the method (return null if you don't know them), and representation above 1% of last year's revenue is now Unresolved until the costs are given. Published migrations: re-publish to get `2026_11_22_000000_add_costs_to_georgian_tax_company_years`.

`YearToDate::highMountainIncome()` (added 2026-11-30) gives the year's income from activity in a high-mountain settlement, which alone 82.2.გ's 6,000 GEL now reaches and counts: a `HighMountainResident` gets it only on a `Pay` that says `inHighMountainSettlement` (and not on salary from a budget organization or a `Status::PublicMedicalInstitution`), where before it reached any income but budget salary — a behaviour change for callers who tagged the relief. Your own `YearToDate` needs the method. Published migrations: re-publish to get `2026_11_30_000000_add_high_mountain_to_georgian_tax_income_entries`.

`YearToDate::highMountainBudgetSalary()` (added 2026-12-04) gives the year's salary from budget organizations for work in a high-mountain settlement (`Pay::highMountainBudgetSalary()`), which alone 82.2.ა.ვ's 3,000 GEL now counts — from every budget organization, where before it counted everything the paying organization had paid the person as salary that year, wherever the work was. A behaviour change for a parent with budget salary from elsewhere, or from two budget organizations. Your own `YearToDate` needs the method. Published migrations: re-publish to get `2026_12_04_000000_add_high_mountain_budget_to_georgian_tax_income_entries`.

Ledger models live in `GeorgianTax\Ledger\Eloquent\Models`, reports in `Mchekhashvili\TaxLegislation\Assessments\Models` — `Assessment::ofCountry('GE')->with('outcomes')`, `AssessedOutcome::where('due_on', '<=', now())` — and money columns cast to `Money`. `Assessment::event()` gives back the original event, to re-assess after a rate change.

**Events.** From tax-legislation, plus Georgia's own:

| Event | When |
|---|---|
| `TaxableEventAssessed` (tax-legislation) | After every `process()` — carries the `TaxReport` |
| `VatRegistrationRequired` | An unregistered supplier's 12-month turnover passed 100,000 GEL (165.1); `deadline()` is 2 working days on |

```php
Event::listen(VatRegistrationRequired::class, fn ($e) => Notification::send($accountants, new RegisterForVat($e->supplier, $e->deadline())));
```

**Queue.** `GeorgianTax::queue($event)` dispatches tax-legislation's `AssessTaxableEvent` on `config('tax-legislation.queue')`. Each event reads the totals earlier ones left, so keep one party's events in order — one worker, or a chain.

**Config** (`config/georgian-tax.php`):

| Key | Default | |
|---|---|---|
| `taxes` | all six, import tax first | Order matters: VAT reads import tax and excise. Add your own `Tax` subclass here. |
| `pipelines.<tax>` | — | Replace a tax's stages and rules without forking: same shape as `Tax::stages()` |
| `ledger` | `eloquent` | `memory` for per-request quotes and tests |
| `books` | `EloquentBooks` | Your `CompanyBooks` implementation |
| `law.source` | `file` | `database` reads rates, thresholds, tables and exemptions, with their history, from tax-legislation's tables |
| `database.*` | default connection, `georgian_tax_` | Connection, table prefix, whether to run the migrations |
| `property.*` | null: the Code's caps | Your municipal councils' property and land rates; each is checked against the cap in force when the rate is fixed (31 December for property, 202.8; 1 April for land, 204.4), and one outside it leaves the assessment unresolved |
| `law.*` | package tables | Point at your own copy of a law table to follow an amendment early (`vendor:publish --tag=georgian-tax-law`) |

**Container.** Stages, rules and taxes are built by the container, so a rule can type-hint any service. `ExciseTable`, `ExciseRules`, `ImportTable`, `LandRates`, `PropertyCaps`, `MunicipalRates`, `YearToDate` and `CompanyBooks` are bindings you can replace. Georgia's rates, thresholds and tables are registered for `GE` in tax-legislation's `CountryTables` (`app(CountryTables::class)->rates('GE')`); register your own for `GE` to replace them, and another country's package keeps its own. The engine, outcomes, `#[Article]` and `Citation` come from tax-legislation.

## Legislation history

Georgia's law lives in `mchekhashvili/tax-legislation`'s tables, per country, with the dates it was in force and the acts behind it. `GeorgiaLegislationSeeder` loads what the Code says today:

| | |
|---|---|
| Legal acts | The Tax Code №3591-IIს of 17 September 2010, in force from 1 January 2011 (Art. 310.1); the 2004 Tax Code it repealed; Law №6942 of 15 July 2020, the latest amendment of Art. 6 |
| Tax types | The six taxes of Art. 6.5–6.6, with their engine classes |
| Rates | Every rate in `resources/law/rates.php`, plus the 204.2 and 204.3 land rates |
| Thresholds | Every amount the engine draws a line at (`resources/law/thresholds.php`): VAT registration, gift and heir limits, small business, agricultural, pension, lottery, the 82.2 personal allowances, the 199.დ import relief limits, family income |
| Tables | The excise table (188.1) and the figures its rules apply (`excise.188.cars`, `excise.188.1.motorcycles`, `excise.188.1.tobacco`, `excise.188¹.1`, `excise.188.3`), import tax lists (197.1–197.3, 199.პ), land rates by municipality (204.1), the caps on the councils' rates (`property.caps`: 202.1, 202.3, 202.3¹, 202.5, 204.1.დ, 204.2.ბ), the periods the engine counts (`income.periods`: 82.1.ვ.ა–გ and ვ.გ's note; `vat.periods`: 181.6.ბ; `excise.periods`: 189.8; `import.periods`: 198.3; `property.periods`: 205.10¹) |
| Exemptions | Each of the 244 exemptions the engine applies (`resources/law/exemptions.php`, generated from the code); their conditions stay in code |

Start dates are left open, meaning in force since before the recorded history. Past taxes and earlier values are added through tax-legislation's forms (`RecordTaxType`, `AmendLaw`, `RepealLaw`, `AbolishTaxType`). Each is saved as a draft and takes effect once approved (`ApproveDraft`); every change logs a revision with its editor, reason and source.

With `GEORGIAN_TAX_LAW_SOURCE=database`, the engine reads the law from that history instead of the files:

- **Rates, thresholds and tables** come from the values in force on the event's day. A change entered with `AmendLaw` applies from its date once approved, with no code change.
- **Exemptions** apply only while recorded in force. A repealed one stops applying from its repeal date.
- **Taxes** run only within their recorded period. A past tax recorded without an engine (the social tax, say) shows in the report as `NotComputed` for events while it was in force.

The whole test suite runs both ways — law from the files and law from the database — with the same results, and CI checks both on Laravel 12 and 13.

## Structure

```
src/
  GeorgianTaxServiceProvider.php   registers Georgia's taxes, ledger, tables, report macros
  Facades/GeorgianTax.php
  Domain/
    Party/        Party, PartyKind, Residency, Regime, Status, Relief, ResidencyResolver (Art. 34)
    Asset/        Asset, AssetType — what an individual sells
    Income/       IncomeKind, SupplyCategory (VAT), HeirOrder, Place
    Goods/        Commodity (HS code and measurements), ImportRelief
    Property/     PropertyItem, PropertyKind, PropertyExemption
    Event/        the verbs: Pay, Sell, Gift, Inherit, Import, TemporaryAdmission, SelfSupply,
                  Refund, Expense, NonMarketDeal, OwnProperty, AcquireForMaturing, ReexportVehicle,
                  TaxFreeExport,
                  CloseYear, PayProfitInstalment, CloseGamblingMonth (with GamblingActivity),
                  CloseNonResidentYear (with NonResidentIncome), ApportionInputVat,
                  CorrectApportionment (with Turnover),
                  CreditFixedAsset, CloseFixedAssetYear (with FixedAsset),
                  PayPropertyInstalment, ClosePropertyYear
  Engine/
    Tax.php       a Georgian tax: country GE, lari, config('georgian-tax.pipelines')
    Deadline.php  when each way of collecting is due under Georgian law
    VehicleRefund.php  the 189.8 and 198.3 refund on a re-exported vehicle
    LawTables.php the excise table and rules, import lists, land rates and property caps
                  as they stood on a day
  IncomeTax/      Assessment → AssessGamblingMonth → IdentifyTaxpayer → ResolveSource → ApplyExemptions
                  → ApplySpecialRegime → ApplyAnnualAllowance → ApplyRules
  Vat/            Supply → IdentifyOperation → ResolvePlaceOfSupply → ApplyExemptions → ApplyLiability
  ProfitTax/      Outflow → IdentifyOutflow → ApplyExemptions → ApplyRules
  Excise/         Duty → RefundReexportedVehicle → IdentifyOperation → CreditMaturing → ApplyExemptions → CreditRawMaterials
                  → ApplyRate
  ImportTax/      Clearance → RefundReexportedCar → IdentifyImport → ChargeTemporaryAdmission
                  → ApplyExemptions → ApplyRules
  PropertyTax/    Holding → CurrentPayment → IdentifyTaxpayer → ApplyExemptions → ApplyRules
  Database/       the base model: table prefix and connection from config
  Ledger/         YearToDate (Georgia's Ledger in CountryLedgers), CompanyBooks; InMemoryLedger,
                  StaticBooks; Eloquent/ ledger, books and models
  Events/         VatRegistrationRequired
  Listeners/      FlagVatRegistration
config/georgian-tax.php
database/migrations/ database/seeders/ — GeorgiaLegislationSeeder
resources/law/    rates.php, thresholds.php, exemptions.php, excise.php, excise_rules.php, import.php, property.php, periods.php
```

## The two pipelines

**Outer — taxes.** `TaxEngine` passes a `TaxReport` through each `Tax`. Each tax adds its outcome and passes it on, so a later tax can read an earlier one: VAT adds import tax and excise to its import base. Both levels run on Laravel's `Illuminate\Pipeline\Pipeline`; every stage has a `handle($subject, $next)` method, like HTTP middleware.

Each tax reads the same event in its own terms. A `Pay` of 1,000 GEL for a service is income to the payee for income tax, a supply by the payee for VAT, and an ordinary cost for profit tax. A `Pay` of a producer's spirits also carries excise.

**Inner — income tax stages.** Each stage either answers or calls `$next`:

| Stage | Article | Answers when |
|---|---|---|
| `AssessGamblingMonth` | 80.7, 80.7¹, 309.16 | The event is a `CloseGamblingMonth`: an individual organizer's month — 20% of a gaming hall's or online gambling's stakes less winnings (81.3¹), 7% of an online totalizator's stakes (309.16), 5% of the online forms' part from foreign citizens (81.3³), declared by the 15th (153.11); any other organizer is left to profit tax (96) |
| `IdentifyTaxpayer` | 79 | The recipient is the state, a resident company (profit tax), or a PE; or there is no income |
| `ResolveSource` | 104 | The income is not Georgian-source |
| `ApplyExemptions` | 82, 103, … | An exemption applies |
| `ApplySpecialRegime` | 83–95⁶ | Micro, small business or fixed-tax business income |
| `ApplyAnnualAllowance` | 82.2 | Never answers alone — reduces the base the rules return |
| `ApplyRules` | 80–81, 130–134, 154 | Always — the list ends with catch-alls |

**Inner — VAT stages:**

| Stage | Article | Answers when |
|---|---|---|
| `ApportionInput` | 177 | The event is mixed-use input VAT: a month's credit at last year's or the month's percentage (`ApportionInputVat`, 177.4.ა–ბ), or the year's correction (`CorrectApportionment`, 177.4; in full under 5%, 177.7); or a fixed asset in mixed use — its first period (`CreditFixedAsset`: all of its VAT when last year's turnover without credit was under 20%, 177.5.ა, else none) and each year end (`CloseFixedAssetYear`: a tenth or fifth given back or credited in the year's share, 177.5–6, 177.8) — each a `Levied`, negative for a credit |
| `IdentifyOperation` | 158–160³ | It isn't a supply, import or deemed supply — salary, a private one-off sale, a gift without credited input VAT |
| `ResolvePlaceOfSupply` | 162–162¹ | The supply is made outside Georgia |
| `ApplyExemptions` | 170–173 | Exempt without credit (`Exempt`), with credit (`ExemptWithCredit`), or an exempt import |
| `ApplyLiability` | 161, 165, 168 | Always — import, reverse charge, foreign supplier, registered supplier, first-supply obligation, or the 100,000 GEL threshold |

An unregistered supplier's supplies below the threshold come back `NotTaxable` but still count toward it. The ledger keeps a rolling 12 months.

**Inner — profit, excise, import and property tax.** Same shape: identify, exempt, then a first-match list of rate rules.

| Tax | Identify | Exemptions | Rates |
|---|---|---|---|
| Profit | 96–97: a resident company paying out — dividend, non-market deal, non-business cost, free supply; a bank or lender closing its year (`CloseYear`, 97.12); a current payment by a company taxed on the year (`PayProfitInstalment`, 155); a gambling organizer closing its month (`CloseGamblingMonth`, 97.9–9³); a non-resident company closing its year of property sales (97.5–6) or rent from non-agents (97.11) (`CloseNonResidentYear`) | 98¹.2, 98³.3, 99, 23¹ | 98.4 banks and lenders 20% of the year's profit, 98.6 gaming halls and online gambling 20% of stakes less winnings, 98.5 their foreign players' part 5%, 309.16 an online totalizator 7% of stakes, 98⁴ representation over 1%, 23.10 international 5%, 23².4 a virtual asset trading platform and its broker 5% from 1 February 2027, 98.1 15% grossed up (a non-resident company's year of property sales or rent: 15% of the net, not grossed up) |
| Excise | 182–187: producer's supply, import, export, gas for vehicles, call termination | 194.5–7; 189 credit for raw materials and for goods acquired for maturing | 188.9–18 cars, 188.1 motorcycles and table, 188.1¹ tobacco, 188¹ alcohol, 188.3 calls |
| Import | 195–196: an import with an HS code; a temporary admission pays 3% a month of it (197.4–5) | 199 by code and by relief | 197.6 cars, 197.3 alcohol in euro, 197.1–2 lists, else 0% |
| Property | 201, 203: an `OwnProperty` holding; a company's 15 June current payment (`PayPropertyInstalment`, 205.3); a company's year in its 1 April declaration (`ClosePropertyYear`, 205.2) | 206, 23.13, 23².6, with the 206.2 leasing carve-out | 204 land, 202.1–3¹ company, 202.5 individual |

Excise and import tax per unit come back as `Levied` (quantity × rate per unit, plus any ad-valorem part). A producer's supply carrying the excise raw materials it was made from (`Pay::$exciseInputs`, each an `ExciseInput` with its tax invoice or customs declaration) comes back with that excise credited, at most down to zero (189.1–4); the notes show the excise before the credit. Excise goods imported or bought for maturing (`AcquireForMaturing`, with the excise paid or payable on them) come back as the credit itself, a negative `Levied` with no cap (189.5); the import or purchase is charged as usual. A car or motorcycle exported within 180 days of its release (`ReexportVehicle`, holding the release's `Import`) comes back as the refund of the excise (189.8) and, for a car, the import tax (198.3) paid on the release, negative `Levied`s dated the export day.

## Adding a rule

```php
#[Article('154.1.x', 'What it covers')]
final class MyRule implements Rule
{
    public function __construct(private SomeService $service) {}   // resolved by the container

    public function assess(Assessment $a): ?Outcome
    {
        if (!$a->is(IncomeKind::Something)) {
            return null;
        }

        return $a->withheld($this, '81.1');   // or ->declared(...), ->unresolved(...)
    }
}
```

List it in `IncomeTax::stages()` under `ApplyRules`, before any more general rule — or, in an app, in `config('georgian-tax.pipelines.income')`. `withheld()` switches to the recipient's declaration on its own when the payer isn't a tax agent (Art. 154.1), so rules never repeat that check.

## Describing a VAT supply

For VAT, `Pay::$amount` is the price without VAT; pass `pricesIncludeVat: true` if it includes it. When an exemption or place-of-supply rule turns on what is supplied, say so:

```php
new Pay($patient, $clinic, IncomeKind::ServiceFee, Money::GEL(200), $today, supply: SupplyCategory::MedicalCare);
new Pay($foreignBuyer, $exporter, IncomeKind::GoodsSupply, Money::GEL(50_000), $today, Place::exportTo('AM'));
new Import($importer, customsValue: Money::GEL(10_000), on: $today, dutiesAndFees: Money::GEL(1000));
new SelfSupply($company, Money::GEL(10_000), $today, SelfSupplyReason::Deregistration);
```

Interest and insurance are treated as financial services, land and securities sales as exempt, and international transport as export transport, without any category given.

A sale to collect a tax debt or another money claim, or out of an insolvency estate, is a `Sell` with a `ForcedSale` naming who carries it out (161¹):

```php
new Sell($debtor, $buyer, $equipment, Money::GEL(11_800), $today,
    forcedSale: new ForcedSale(ForcedSaleKind::Enforcement, by: $bailiff));
```

VAT is then charged on the price ÷ 1.18 whether or not the owner is a VAT payer, with no exemption of the Code (shares and other intangibles included, as 13.1 counts them as goods), and is withheld by the one selling; a VAT-payer buyer credits it (176.1.დ). Only 161¹'s own exceptions are not taxed: a flat or house, land, a passenger car or motorcycle, and an individual's property, when collecting a debt; an individual entrepreneur's flat or house, land, a motor vehicle and agricultural machinery, from an insolvency estate not sold as one complex (`asWhole: true`). Say a motorcycle, another motor vehicle or agricultural machinery with `item: ForcedSaleItem::…`. The day of payment is the Minister of Finance's order's (161¹.4), not modelled: the outcome's due date is the 15th of the next month. 309.57 leaves an electricity distributor's insolvency estate (`Status::ElectricityDistributor`) to the ordinary rules.

Goods given as security for a contractual obligation that pass into the creditor's ownership are a `Sell` to the creditor with a `Collateral` giving their market price (161.1.ბ):

```php
new Sell($debtor, $lender, $equipment, Money::GEL(8_000), $today,
    collateral: new Collateral(marketPrice: Money::GEL(10_000)));
```

The creditor then reverse-charges VAT on the market price without VAT (161.2.ბ, 161.3.ბ), whoever gave the goods (an individual's one-off transfer included); a creditor registered as a VAT payer does not, and is deemed to have credited as much (161.5: `NotTaxable`). Exempt goods keep their exemption (161.6.ა), and an individual's — or individual entrepreneur's — flat or house with its land is not reverse-charged (161.6.ბ). The `price` is still what income and profit tax read; the day of payment is the Minister of Finance's order's (161.4), not modelled: the outcome's due date is the 15th of the next month.

Foreign goods bought in a customs warehouse, or from a free-industrial-zone company, and then released into free circulation by the buyer are a `Sell` to the buyer with a `WarehousePurchase` holding that release as its own `Import` (161.1.გ–დ, 164¹.4–5):

```php
$release = new Import($importer, customsValue: Money::GEL(10_000), on: $today, dutiesAndFees: Money::GEL(500));

new Sell($trader, $importer, $goods, Money::GEL(12_000), $today,
    warehousePurchase: new WarehousePurchase(WarehouseSource::CustomsWarehouse, $release));
```

The `Import` pays its VAT at customs on the import amount, as any import; the `Sell` has the buyer reverse-charge the rest (161.2.გ): the positive difference of the purchase price over the import amount when neither the import nor the supply is exempt (161.3.გ.ა, დ.ა — here 18% of 1,500), the whole purchase price when the import is exempt under 173 but the supply is not (161.3.გ.ბ, დ.ბ). When the supply is exempt (170–172, by the `Import`'s `goods`), nothing is reverse-charged (161.6.ა) and a taxed import pays at customs only (164¹.4–5.გ); the customs warehouse's own exemption (172.4.რ) excepts this case. The import amount is read as the import's taxable amount (164¹.1–2), so give its `dutiesAndFees` (zero if none): without them the outcome is Unresolved. A registered buyer charges it too and credits it; a FIZ seller must have `Status::FreeIndustrialZone`. The day of payment is the Minister of Finance's order's (161.4), not modelled: the outcome's due date is the 15th of the next month.

A citizen of a foreign country taking goods bought in Georgia out of the country has the VAT paid on them back (181.5): a `TaxFreeExport` holds the purchase the receipt records, a `Sell` to the shopper, and the day the goods left:

```php
$tourist = new Party('anna', PartyKind::Individual, Residency::NonResident, country: 'DE', citizenship: 'DE');

new TaxFreeExport(
    purchase:   new Sell($shop, $tourist, $goods, Money::GEL(1_000), $today),
    exportedOn: new DateTimeImmutable('2026-12-20'),
);
```

VAT assesses the purchase as it was on its day and answers with the refund of what it charged (here 180 GEL), or of `vatPaid:` when the receipt's VAT is given: a negative `Levied` for the shopper, dated the day the goods left. 181.6 sets the conditions: a special receipt issued by an authorized seller (`specialReceipt: false` if not: no refund), the goods taken out within 3 months of the purchase (to the same day of the third month, 3.4), and the receipt's goods worth more than 200 GEL without VAT (the `Sell`'s price). A citizen of Georgia (`citizenship: 'GE'`, the default) or a company gets nothing. The criteria for an authorized seller, the goods left out and the refund's procedure are the Minister of Finance's (181.7), not in `docs/law`: flag goods on the Minister's list with `excludedByMinister: true`.

## What the engine does not decide

It returns `Unresolved`, with the citation, where the Code hands the rule to another act:

- free-industrial-zone salaries (Government resolution, 153.9);
- international organizations with diplomatic status (Minister's order, 153.8).

Outside the per-event model:

- fixed-tax amounts per object (95³.1.ა);
- the annual recalculation with deductions (Chapter XV);
- the monthly netting of output against input VAT (`creditableBy` says who may credit, not how much); mixed-use input VAT is apportioned (177.1–4, 177.7), but the input VAT and turnover are the caller's figures, fixed assets in mixed use are spread over their 10 or 5 years (177.5–6, 177.8) from the caller's yearly turnover, and the credit on registration, deregistration or a fixed asset's supply (177.10, on the Minister's terms) is not modelled;
- a free-industrial-zone company's 4% on goods it supplies to, or buys from, a person registered under Georgian law (25.2–4), a payment the Code does not count among its taxes;
- banks' and lenders' gross income and deductions (97.12, Chapters XIV–XV): `CloseYear` takes them, and the losses still carried (121.4), from the caller;
- the profit tax a current payment is based on (155.1): `PayProfitInstalment` takes last year's tax, and last year's and the year's expected taxable profit for a 155.3 reduction, from the caller; 155.4's interest when the year does not bear the reduction out is named in the notes, not computed; an individual entrepreneur's current payments of income tax are not modelled;
- a non-resident company's year of property sales (97.5–6) or rent from non-agents (97.11): `CloseNonResidentYear` takes the part (`NonResidentIncome::PropertySales` or `::Rent`, one event each), the year's Georgian-source gross income and deductions under it, and the losses still carried (121.4), from the caller. The rent itself is no longer charged 10% under 134.1.ე when the payer is not a tax agent (since 2026-11-28), nor is a non-resident company's `Sell` (since 2026-12-03; it was charged 10% of the gain under 134.1.ე) — behaviour changes for callers who relied on them. A sale whose proceeds a broker pays out (154.1.ლ) is left at 134.1.ე for now. `CloseRentalYear` (2026-11-28) is now `CloseNonResidentYear` with `NonResidentIncome::Rent` as its third argument;
- a gambling organizer's month (97.9–9³; an individual's, 80.7, 80.7¹, 309.16, in income tax since 2026-12-12): `CloseGamblingMonth` takes the stakes received and winnings paid, per activity and per group of players, from the caller; which dividend that profit funds (97.9² deems it paid first) is the caller's to count: tag the dividend `Pay`, and any cost (`Expense`), gift (`Gift`), deal off the market price (`NonMarketDeal`, 98¹.4) or shortage (`SelfSupply` of `SelfSupplyReason::Shortage`, 98³.2) in the gambling part, with `gamblingPart: GamblingActivity::…`, and profit tax leaves it out of 97.1's objects (an organization or a Georgian PE: Unresolved, as only 97.1 sets the part aside). The partner's withholding on such a dividend is exempt under 130.9 only for a gaming hall's or online gambling's part (and 2025+ `profitYear`): since 2026-12-05 a `Status::GamblingOrganizer`'s dividend without that tag, or from an online totalizator's part, is withheld at 5% (130.1), where before the status alone exempted it — a behaviour change;
- excise credit on exports (189.1) and a refund instead of the 189 credit;
- the property tax a company's current payment is based on (205.3): `PayPropertyInstalment` takes last year's tax, and the year's expected tax for a 205.4 reduction, from the caller;
- 205.5's interest when the year does not bear out a 205.4 reduction: `ClosePropertyYear` says in its notes that it is due, from 15 June to the declaration's day, but does not compute it, as 272.2 charges interest on a company's arrears net of its overpayments across taxes;
- a bankrupt company's property declarations (205.10¹): `ClosePropertyYear`'s `bankruptcyOpened` (the day the order opening bankruptcy entered into force) brings a declaration not yet filed forward to 15 days after it, and answers Unresolved for a year after the opening year, for which none is filed; the opening year's part up to the opening (its items and months) is the caller's to give. A dissolving company's declaration within 5 working days of the liquidation's registration (205.10) is not modelled, as working days need the holidays (3.2, 3.6).

A person distributing electricity under the Law on Electricity and Natural Gas is the caller's to say (`Status::ElectricityDistributor`): 309.57 sets the Code's bankruptcy rules aside for it, so tagged `Status::Bankrupt` as well it is taxed as any other — its income and the salaries it pays are not exempt (82.1.ჰ–ჰ¹), nor its distributions (99.1.ფ) or property (206.1.ჰ4), `ClosePropertyYear` keeps 1 April for its declaration whatever `bankruptcyOpened` says (205.10¹), and its insolvency estate is sold under the ordinary rules (161¹.2). The other rules 309.57 names (153.5¹, 165¹.3.დ, 165².2.დ, 168.5, 272.3¹) are declaration, deregistration and interest rules not modelled here.

A convertible virtual asset trading platform (23².1.ა) and the brokerage company related to it (23².1.ბ) are the caller's to say (`Status::VirtualAssetPlatform`, `Status::VirtualAssetBroker`; the Government grants both statuses, 23².7, and whether a broker does only the brokerage 23² permits through the platform's infrastructure and is under its unified control, 23².1.ბ.ა–ბ.ბ, is the caller's to check). 23², added by Law №1975-VIმს-XIმპ of 10.12.2026, takes effect on 1 February 2027: from that day their distributions and 97.1.ბ–დ outflows (representation over the limit included) are taxed at 5%, grossed up by 0.95 (23².3–5), and their dividends are free of withholding (23².2); from the tax year 2028 their property other than land is exempt (23².6) — 2027's is Unresolved, as the Code does not say whether the part of the year before 1 February counts. 23² reaches only the profit of administering the platform or of the permitted brokerage, and its outflows: an outflow of any other activity is the caller's to keep apart, as for a free-industrial-zone company. A dividend out of the net profit of a reporting period before the status was granted is taxed by the general rules (309.148, the same law's transitional provision): 15% grossed up by 0.85 at the company, withheld at 5% under 130.1 at the partner's — give the dividend's `profitYear` (and `profitMonth`, a company's reporting period being the calendar month, 135.2) and the status's day in `Party::$statusSince`; without them the dividend is taken to be of the regime's profit, and profit of the period the status was granted in, after its first day, is `Unresolved`. Since 2026-12-29 an international company's property other than land is exempt too (23.13), where it was taxed — a behaviour change. Since 2027-01-01 its representation over the limit is taxed at 23.10's 5%, grossed up by 0.95 (23.9 makes its object 97.1's, which names it in 97.1.დ; 23.11), where it was taxed at 98.1's 15% — a behaviour change.

A win in an international gambling tournament (8.57, as the Law on Organizing Lotteries, Gambling and Other Prize Games defines it; whether a tournament is one is the caller's to say) is a `Pay` of `IncomeKind::InternationalTournamentWin`; a win in a casino's or gambling club's other tournament is `IncomeKind::TournamentWin`. The casino withholds 20% (154.1.ე; 81.3⁴ for the international tournament, 81.1 for the other), and a foreign citizen's win is exempt when the tournament's prize fund (`prizeFund`, required for a foreign citizen's win) exceeds 3,000,000 GEL (82.1.ძ²). 8.57, 81.3⁴ and 82.1.ძ² were added by Law №1904/5-VIმს-XIმპ of 28.10.2026 and are in force from its publication, 30 October 2026, as the law says; before then an international tournament's win is taxed as any casino tournament's. A non-resident's win is withheld under 134.1.ე (10%), as a lottery win is.

Which state enterprises the Government names under 202.2.ბ is the caller's to say (`Party::company('railway', Status::ListedStateEnterprise)`): their real estate is taxed at book value, not revalued under 202.1.ა–დ.

Which medical institutions the state or a municipality founded is the caller's to say (`Status::PublicMedicalInstitution`): their salaries, like a budget organization's, are outside 82.2.გ's high-mountain allowance.

The passenger allowance (`ImportRelief::TravellerAllowance`, 199.დ.გ–დ.გ¹, 194.5.ბ–ბ²) relieves only the tobacco products and alcohol it lists, whatever their value; the quantities (200 cigarettes, 1 litre of spirits…) are the caller's to check. Before 2026-12-01 it relieved any goods, of import tax and excise alike, so an import tagged with it loosely (a laptop, a car) is now taxed — a behaviour change. A parcel's excise relief (`PostalSmall`, 194.5.ბ¹) likewise reaches only its tobacco and alcoholic drinks.

A side-car of heading 8711 presented on its own is the caller's to say (`new Commodity('8711 90', sideCar: true)`): no subheading gives it a code of its own, and 188.1 row 4¹ leaves it out of the motorcycles' excise.

Where an amount needs something only the caller knows — a retail price for cigarettes, the euro rate for alcohol, last year's family income for property tax — the engine returns `Unresolved` or `NotTaxable` naming it.

## Rates

`resources/law/rates.php` maps each article to `[effective-from => percent]`. The percents match the 30/09/2026 consolidation. The dates are not historic, so check the rate history before assessing pre-2026 events. The exceptions are the gambling rates, dated by the laws that set them: 81.3¹ (15%) from 1 January 2024, as restated by Law №3902-XIIIმს-Xმპ of 13.12.2023, which also gave 97.9¹ its object and 98.1 its 15% for it (a company's gaming hall or online gambling month in 2024 is taxed at 98.1); 309.16 (7% of the month's stakes) from 1 January 2017, as restated by Law №97-Iს of 16.12.2016; 98.3 (10%, online games of chance) from 1 January 2022, added by Law №1191-VIIრს-Xმპ of 22.12.2021, to 1 January 2024, when №3902 deleted it (a `null` in the history: repealed from that day); 81.3¹ (15%) and 309.16 (7%) from 1 June 2024, as restated by Law №2590-XIმს-Xმპ of 09.02.2023; 81.3³ and 98.5 (5%, the part from foreign citizens) from 1 December 2024, added by Law №4364-XIVმს-Xმპ of 27.06.2024; 81.3¹ (20%) and 98.6 from 1 January 2025, by Law №134-Iმს-XIმპ of 13.12.2024. 23².4 (5%, a virtual asset trading platform and its broker) begins on 1 February 2027, added by Law №1975-VIმს-XIმპ of 10.12.2026; 81.3⁴ (20%, an international gambling tournament's win) and the 82.1.ძ² prize fund on 30 October 2026, by Law №1904/5-VIმს-XIმპ of 28.10.2026. A month before a rate's first day is `Unresolved`, and the seeder records each value from its day under its law. Since 2026-12-21 a company's gaming hall or online gambling month in 2024, and an individual's from January to May 2024, are taxed at 15% where they answered `Unresolved` — a behaviour change. Since 2027-01-02 an online totalizator's month from 2017 is taxed at 309.16, a company's online gambling month of 2022–2023 at 98.3, and a company's online gambling before 2022 or gaming hall before 2024 answers `NotTaxable` (97.1: no monthly object then), all where they answered `Unresolved`.

`resources/law/excise.php` (188.1 table), `excise_rules.php` (the figures the excise rules apply: cars 188.9–17, motorcycles and tobacco 188.1 and 188.1¹, alcohol 188¹.1, calls 188.3), `import.php` (197 lists and 199.პ) `property.php` (204 land rates by municipality, and the caps on the councils' rates) and `periods.php` (the lengths of time the engine counts: the 82.1.ვ holding periods, the 3 months of 181.6.ბ, the 180 days of 189.8 and 198.3, the 15 days of 205.10¹) hold the tables; `thresholds.php` the amounts the law draws lines at. Override any of them through `config('georgian-tax.law')`.

The tobacco rows of `excise_rules.php` (188.1 with 188.1¹) carry their history under `from`: on 1 January 2024, as the consolidated text of then gave them (matsne 1043717, publication 218; restated unchanged by Law №4203-XIVმს-Xმპ of 29.05.2024), cigarettes and heated tobacco 1.70 and cigarillos 2.20 per 20, each plus 30% of the retail price; from 1 January 2025, Law №134-Iმს-XIმპ of 13.12.2024 (cigarettes 1.90, heated tobacco 1.85, cigarillos 2.40 per 20, each plus 30% of the retail price); from 1 January 2026, Law №1114-IVმს-XIმპ of 26.11.2025 (cigarettes 2.75 and heated tobacco 2.70 plus 20%, local quota cigarettes 1.30 plus 15%, cigarillos unchanged). A 2025 import of cigarettes is now assessed at 2025's rates (it was at 2026's), local quota cigarettes in 2025 as other cigarettes, and cigarettes, heated tobacco or cigarillos before 2024 answer `Unresolved` (no rate recorded; 2024 is where the reading starts, not when its figures began) — a behaviour change. Since 2026-12-20 the reading starts on 15 July 2020 (consolidated publication 167, checked against publications 173, 194 and 206): cigarettes 1.70 plus 30%, heated tobacco — 2403 99 900 01/02 until Law №4022-XIIIმს-Xმპ of 15.12.2023 renumbered it 2404 11 000 00 from 26 January 2024 (the `heated_2403` row) — 1.70 plus 30%, and cigarillos 2.20 per 20 from the 188.1 table alone until Law №2768-XIმს-Xმპ of 05.04.2023 added 188.1¹.გ's 30% from 18 April 2023; so those goods from 15 July 2020 to 2023 are taxed where they answered `Unresolved`, and only an earlier day does. The seeder records each row from its day under its law. The tobacco rows of `excise.php` (188.1) carry theirs the same way, as a rate per unit under `from`: raw and smoking tobacco 60 GEL/kg from 1 January 2024 and 30 from 13 June 2024 (Law №4203); cigars 1.90 per stick and nicotine liquids 1.00 per ml (their rows from 26 January 2024, when Law №4022 renumbered the HS codes) until Law №134 set 2.10 and 1.20 from 1 January 2025; Law №1114 restated all of them unchanged. A 2024 event of these goods is now assessed at 2024's rates (it took today's), and one before their first date answers `Unresolved` (it was taxed at today's) — a behaviour change. These rows too are read from 15 July 2020 (60 GEL/kg, cigars 1.90), and the e-cigarette liquids of then, 3824 90 980 01, have their own row: 0.20 per ml, 1.00 from 18 April 2023 (Law №2768), ended on 26 January 2024 (Law №4022; a null in a row's history ends it, and the seeder repeals it under that law). A row of the 188.1 table not in force on the day for goods that are excise goods leaves the excise `Unresolved`.

## Tests

```
composer install
composer test
```

Pest on Orchestra Testbench. `tests/Taxes` has one file per tax with one test per catalogued case, plus checks that every rule cites an article. `tests/Laravel` covers the provider, config, facade, Eloquent ledger, stored reports, events, queue, the Georgia legislation seeder, and amending the law through the forms.

```
GEORGIAN_TAX_LAW_SOURCE=database composer test    # the same suite, the law read from the database
```

CI runs both modes on Laravel 12 and 13.

## License

MIT
