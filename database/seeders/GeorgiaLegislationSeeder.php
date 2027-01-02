<?php

declare(strict_types=1);

namespace GeorgianTax\Database\Seeders;

use GeorgianTax\Engine\Periods;
use GeorgianTax\Excise\Excise;
use GeorgianTax\ImportTax\ImportTax;
use GeorgianTax\IncomeTax\IncomeTax;
use GeorgianTax\ProfitTax\ProfitTax;
use GeorgianTax\PropertyTax\PropertyCaps;
use GeorgianTax\PropertyTax\PropertyTax;
use GeorgianTax\Vat\Vat;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Mchekhashvili\Countries\Database\Seeders\CountrySeeder;
use Mchekhashvili\Countries\Models\Country;
use Mchekhashvili\Money\Money;
use Mchekhashvili\TaxLegislation\Legislation\ActKind;
use Mchekhashvili\TaxLegislation\Legislation\Models\Exemption;
use Mchekhashvili\TaxLegislation\Legislation\Models\LegalAct;
use Mchekhashvili\TaxLegislation\Legislation\Models\TableEntry;
use Mchekhashvili\TaxLegislation\Legislation\Models\TaxRate;
use Mchekhashvili\TaxLegislation\Legislation\Models\TaxType;
use Mchekhashvili\TaxLegislation\Legislation\Models\Threshold;
use Mchekhashvili\TaxLegislation\Legislation\TaxLevel;
use Mchekhashvili\TaxLegislation\Revisions\Editor;

/**
 * Georgia's tax law as it stands, into mchekhashvili/tax-legislation's tables:
 *
 *   legal acts   the Tax Code of 17 September 2010 (№3591-IIს, in force 1 January 2011, Art. 310.1),
 *                the 2004 Tax Code it repealed (Art. 310.2.ა), Law №6942 of 15 July 2020,
 *                the latest amendment of Art. 6, and the laws that set the gambling rates:
 *                №97-Iს of 16 December 2016 (309.16 from 1 January 2017);
 *                №1191-VIIრს-Xმპ of 22 December 2021 (97.9¹, 98.3 from 1 January 2022);
 *                №3902-XIIIმს-Xმპ of 13 December 2023 (81.3¹, 97.9¹, 98.1 from 1 January 2024;
 *                98.3 deleted);
 *                №2590-XIმს-Xმპ of 9 February 2023 (81.3¹, 309.16 from 1 June 2024) with
 *                №3903-XIIIმს-Xმპ of 13 December 2023, which amended it before it took effect;
 *                №4364-XIVმს-Xმპ of 27 June 2024 (81.3³, 98.5 from 1 December 2024); and
 *                the laws that set the tobacco rates: №2768-XIმს-Xმპ of 5 April 2023 (188.1¹.გ and
 *                the e-cigarette liquids' row from 18 April 2023); №4022-XIIIმს-Xმპ of
 *                15 December 2023 (the 188.1 table's codes from 26 January 2024);
 *                №4203-XIVმს-Xმპ of 29 May 2024 (restated the 188.1 table's tobacco column
 *                from 13 June 2024);
 *                №134-Iმს-XIმპ of 13 December 2024 (81.3¹, 98.6 and the tobacco rates from
 *                1 January 2025); №1114-IVმს-XIმპ of 26 November 2025 (the tobacco rates from
 *                1 January 2026); №1904/5-VIმს-XIმპ of 28 October 2026 (81.3⁴ and 82.1.ძ²'s
 *                prize fund from its publication, 30 October 2026); №1975-VIმს-XIმპ of
 *                10 December 2026 (23².4 from 1 February 2027)
 *   tax types    the six taxes Art. 6.5–6.6 lists
 *   rates        resources/law/rates.php, by article
 *   tables       the excise (188.1), import tax (197, 199.პ) and land (204.1) tables, the
 *                figures the excise rules apply (resources/law/excise_rules.php), and the caps on
 *                the councils' property tax rates (202, 204: `property.caps`), and the periods
 *                the engine counts (82.1.ვ, 189.8, 198.3: resources/law/periods.php)
 *   thresholds   resources/law/thresholds.php — every amount the engine draws a line at
 *   exemptions   resources/law/exemptions.php — that each exemption exists; conditions stay in code
 *
 * Values come from the consolidated publication of 30/09/2026. Their start dates are left open
 * (`null`: in force since before the history recorded here); add the history with amend(). The
 * exceptions are the values in ENACTED (and THRESHOLDS_ENACTED), whose start is known: each begins on the day the law that
 * set it took effect, and names that law as its act — and the table rows excise.php and
 * excise_rules.php give a history ('from'), each value from its date under the law TABLES_ENACTED names
 * (a null in rates.php repeals the rate from that date, under the law ENACTED names)
 * (a null in the history repeals the row from that date, under that law).
 * Its changes are logged as revisions by "seeder:…", with the consolidation as source.
 *
 * Safe to run again: it replaces what it seeded before for Georgia.
 *
 *     php artisan db:seed --class="GeorgianTax\Database\Seeders\GeorgiaLegislationSeeder"
 */
final class GeorgiaLegislationSeeder extends Seeder
{
    private const string LAW = __DIR__ . '/../../resources/law/';

    /**
     * Rate values that began with a known amending law (its number in acts()), by the date
     * rates.php gives them. A first value named here is seeded from that date rather than left
     * open; a later one is amended under that law rather than under the Code.
     *
     * @var array<string, array<string, string>>
     */
    private const array ENACTED = [
        '81.3¹' => [
            '2024-01-01' => '3902-XIIIმს-Xმპ', // restated, 15% (the earlier text is not at hand)
            '2024-06-01' => '2590-XIმს-Xმპ',   // restated, 15%
            '2025-01-01' => '134-Iმს-XIმპ',  // replaced, 20%
        ],
        '309.16' => [
            '2017-01-01' => '97-Iს',           // restated, 7% of the month's stakes (5% of the income before, not recorded)
            '2024-06-01' => '2590-XIმს-Xმპ',   // restated, 7%
        ],
        '98.3' => [
            '2022-01-01' => '1191-VIIრს-Xმპ',  // added with 97.9¹: online games of chance, 10%
            '2024-01-01' => '3902-XIIIმს-Xმპ', // deleted (null in rates.php: repealed under this law)
        ],
        '81.3³' => ['2024-12-01' => '4364-XIVმს-Xმპ'],  // added
        '98.5' => ['2024-12-01' => '4364-XIVმს-Xმპ'],   // added
        '98.6' => ['2025-01-01' => '134-Iმს-XIმპ'],     // added after 98.5
        '23².4' => ['2027-02-01' => '1975-VIმს-XIმპ'],  // added with the rest of 23²
        '81.3⁴' => ['2026-10-30' => '1904/5-VIმს-XIმპ'], // added: a win in an international gambling tournament
    ];

    /**
     * Thresholds that began with a known amending law, by key and the date thresholds.php gives them,
     * as ENACTED for rates.
     *
     * @var array<string, array<string, string>>
     */
    private const array THRESHOLDS_ENACTED = [
        'tournament_prize_fund' => ['2026-10-30' => '1904/5-VIმს-XIმპ'], // 82.1.ძ², added
    ];

    /**
     * Table rows' values by the date excise.php or excise_rules.php gives them under 'from': the law that set them.
     *
     * @var array<string, array<string, string>>
     */
    private const array TABLES_ENACTED = [
        'excise.188.1' => [
            // 2020-07-15 and 2024-01-01: not named, so the Code's, as for the tobacco rules below.
            '2023-04-18' => '2768-XIმს-Xმპ',   // restated row 12: e-cigarette liquids 0.2 → 1.0
            '2024-01-26' => '4022-XIIIმს-Xმპ', // renumbered: liquids 3824 90 980 01 → 2404 12, 2404 19 900
            '2024-06-13' => '4203-XIVმს-Xმპ',  // restated the tobacco column: tobacco by weight 60 → 30
            '2025-01-01' => '134-Iმს-XIმპ',    // cigars 2.1, nicotine liquids 1.2
        ],
        'excise.188.1.tobacco' => [
            // 2020-07-15 and 2024-01-01: not named, so the Code's — the figures as the consolidation
            // of then gave them, a starting point rather than the law that set them.
            '2023-04-18' => '2768-XIმს-Xმპ',   // added 188.1¹.გ: cigarillos + 30%
            '2024-01-26' => '4022-XIIIმს-Xმპ', // heated tobacco 2403 99 900 01/02 → 2404 11 000 00
            '2025-01-01' => '134-Iმს-XIმპ',   // replaced the 188.1 table's tobacco column
            '2026-01-01' => '1114-IVმს-XIმპ', // replaced it again, and 188.1¹.ა–ბ; added 188.1¹.ა¹
        ],
    ];

    public function run(): void
    {
        if (!Country::query()->where('alpha2', 'GE')->exists()) {
            $this->call(CountrySeeder::class);
        }

        $georgia = Country::code('GE');

        app(Editor::class)->as('seeder:' . self::class, 'Georgian tax law as consolidated on 30/09/2026', 'https://matsne.gov.ge/ka/document/view/1043717')->run(fn () => DB::transaction(function () use ($georgia) {
            $types = TaxType::query()->ofCountry($georgia)->pluck('id');
            foreach ([TaxRate::class, Threshold::class, Exemption::class, TableEntry::class] as $model) {
                $model::query()->whereIn('tax_type_id', $types)->delete();
            }
            TaxType::query()->whereIn('id', $types)->update(['replaces_id' => null]);
            TaxType::query()->whereIn('id', $types)->delete();
            LegalAct::query()->ofCountry($georgia)->update(['amends_id' => null]);
            LegalAct::query()->ofCountry($georgia)->delete();

            [$code, $laws] = $this->acts($georgia);
            $taxes = $this->taxTypes($georgia);

            $this->rates($taxes, $code, $laws);
            $this->tables($taxes, $code, $laws);
            $this->thresholds($taxes, $code, $laws);
            $this->exemptions($taxes, $code);
        }));
    }

    /** @return array{0: LegalAct, 1: array<string, LegalAct>} the Code, and the amending laws ENACTED names, by number */
    private function acts(Country $georgia): array
    {
        LegalAct::query()->create([
            'country_id' => $georgia->id, 'kind' => ActKind::Code, 'title' => 'Tax Code of Georgia (2004)',
            'issuer' => 'Parliament of Georgia', 'published_on' => '2004-12-30',
            'url' => 'https://matsne.gov.ge/ka/document/view/32842',
            'notes' => 'Legislative Herald of Georgia №41, 30.12.2004, art. 200. Repealed from tax periods starting 1 January 2011 by the 2010 Tax Code, Art. 310.2.ა.',
        ]);

        $code = LegalAct::query()->create([
            'country_id' => $georgia->id, 'kind' => ActKind::Code, 'number' => '3591-IIს', 'title' => 'Tax Code of Georgia',
            'issuer' => 'Parliament of Georgia', 'adopted_on' => '2010-09-17', 'effective_on' => '2011-01-01',
            'url' => 'https://matsne.gov.ge/ka/document/view/1043717',
            'notes' => 'In force from 1 January 2011 (Art. 310.1). Values seeded from the consolidated publication of 30/09/2026.',
        ]);

        LegalAct::query()->create([
            'country_id' => $georgia->id, 'kind' => ActKind::Law, 'number' => '6942', 'title' => 'Law of Georgia',
            'issuer' => 'Parliament of Georgia', 'adopted_on' => '2020-07-15', 'published_on' => '2020-07-28',
            'url' => 'https://matsne.gov.ge/ka/document/view/4917364', 'amends_id' => $code->id,
            'notes' => 'The latest amendment of Art. 6, the list of taxes.',
        ]);

        $law134 = LegalAct::query()->create([
            'country_id' => $georgia->id, 'kind' => ActKind::Law, 'number' => '134-Iმს-XIმპ', 'title' => 'On Amendments to the Tax Code of Georgia',
            'issuer' => 'Parliament of Georgia', 'adopted_on' => '2024-12-13', 'effective_on' => '2025-01-01',
            'url' => 'https://matsne.gov.ge/ka/document/view/6328917', 'amends_id' => $code->id,
            'notes' => 'In force from 1 January 2025 (Art. 2). Replaced 81.3¹, 98.1, 130.1 and the tobacco column of the 188.1 table; added 98.6 and 130.9.',
        ]);

        $law1114 = LegalAct::query()->create([
            'country_id' => $georgia->id, 'kind' => ActKind::Law, 'number' => '1114-IVმს-XIმპ', 'title' => 'On Amendments to the Tax Code of Georgia',
            'issuer' => 'Parliament of Georgia', 'adopted_on' => '2025-11-26', 'published_on' => '2025-11-28', 'effective_on' => '2026-01-01',
            'url' => 'https://matsne.gov.ge/ka/document/view/6681174', 'amends_id' => $code->id,
            'notes' => 'In force from 1 January 2026 (Art. 2). Replaced the tobacco column of the 188.1 table and 188.1¹.ა–ბ (20% of the retail price); added 188.1¹.ა¹ (local quota cigarettes, 15%) and 188.11.',
        ]);

        $law4203 = LegalAct::query()->create([
            'country_id' => $georgia->id, 'kind' => ActKind::Law, 'number' => '4203-XIVმს-Xმპ', 'title' => 'On Amendments to the Tax Code of Georgia',
            'issuer' => 'Parliament of Georgia', 'adopted_on' => '2024-05-29', 'published_on' => '2024-06-13', 'effective_on' => '2024-06-13',
            'url' => 'https://matsne.gov.ge/ka/document/view/6177582', 'amends_id' => $code->id,
            'notes' => 'In force on publication (Art. 2). Restated the tobacco column of the 188.1 table: raw, smoking, chewing and snuff tobacco 30 GEL/kg; cigars 1.9 per stick; cigarillos 2.2, cigarettes 1.7 and heated tobacco (2404 11 000 00) 1.7 per 20; nicotine liquids (2404 12, 2404 19 900 00) 1.0 per ml.',
        ]);

        $law2768 = LegalAct::query()->create([
            'country_id' => $georgia->id, 'kind' => ActKind::Law, 'number' => '2768-XIმს-Xმპ', 'title' => 'On Amendments to the Tax Code of Georgia',
            'issuer' => 'Parliament of Georgia', 'adopted_on' => '2023-04-05', 'published_on' => '2023-04-18', 'effective_on' => '2023-04-18',
            'url' => 'https://matsne.gov.ge/ka/document/view/5771372', 'amends_id' => $code->id,
            'notes' => 'In force on publication but for Art. 1.12 and 1.13.ბ, from 1 January 2024 (Art. 2). Art. 1.16: restated row 12 of the 188.1 table (e-cigarette liquids, 3824 90 980 01, 1 GEL per ml), added row 13 and 188.1¹.გ (cigarillos, 2402 10 000 02: the table rate + 30% of the retail price), restated 188.1².',
        ]);

        $law4022 = LegalAct::query()->create([
            'country_id' => $georgia->id, 'kind' => ActKind::Law, 'number' => '4022-XIIIმს-Xმპ', 'title' => 'On Amendments to the Tax Code of Georgia',
            'issuer' => 'Parliament of Georgia', 'adopted_on' => '2023-12-15', 'published_on' => '2023-12-28', 'effective_on' => '2024-01-26',
            'url' => 'https://matsne.gov.ge/ka/document/view/6003250', 'amends_id' => $code->id,
            'notes' => 'Art. 1.16 (Art. 188) in force on the 30th day after publication (Art. 2.3), the day the consolidated publication 218 dates 26 January 2024; the rest mostly on publication (Art. 2.1–2). Replaced the HS codes of the 188.1 table: heated tobacco 2403 99 900 01/02 → 2404 11 000 00 (1.7 per 20), e-cigarette liquids 3824 90 980 01 → 2404 12 000 00 and 2404 19 900 00 (1.0 per ml).',
        ]);

        $law2590 = LegalAct::query()->create([
            'country_id' => $georgia->id, 'kind' => ActKind::Law, 'number' => '2590-XIმს-Xმპ', 'title' => 'On Amendments to the Tax Code of Georgia',
            'issuer' => 'Parliament of Georgia', 'adopted_on' => '2023-02-09', 'effective_on' => '2024-06-01',
            'url' => 'https://matsne.gov.ge/ka/document/view/5713402', 'amends_id' => $code->id,
            'notes' => 'In force from 1 June 2024 (Art. 2). Restated 80.7–8, 81.3¹ (15%), 82.1.ძ, 97.9–9¹, 135.3–4, 154.1.ე¹, 259.4.კ and 309.16 (7%): the gambling organizers\' monthly object.',
        ]);

        LegalAct::query()->create([
            'country_id' => $georgia->id, 'kind' => ActKind::Law, 'number' => '3903-XIIIმს-Xმპ', 'title' => 'On Amendments to the Law of Georgia on Amendments to the Tax Code of Georgia',
            'issuer' => 'Parliament of Georgia', 'adopted_on' => '2023-12-13', 'published_on' => '2023-12-25',
            'url' => 'https://matsne.gov.ge/ka/document/view/5997217', 'amends_id' => $law2590->id,
            'notes' => 'In force on publication (Art. 2). Amended Art. 1 of Law №2590-XIმს-Xმპ before it took effect, giving 81.3¹ its 15%.',
        ]);

        $law97 = LegalAct::query()->create([
            'country_id' => $georgia->id, 'kind' => ActKind::Law, 'number' => '97-Iს', 'title' => 'On Amendments to the Tax Code of Georgia',
            'issuer' => 'Parliament of Georgia', 'adopted_on' => '2016-12-16', 'published_on' => '2016-12-23', 'effective_on' => '2017-01-01',
            'url' => 'https://matsne.gov.ge/ka/document/view/3494417', 'amends_id' => $code->id,
            'notes' => 'In force from 1 January 2017 but for Art. 1.2–3 (Art. 2.1). Art. 1.13.ა restated 309.16: an online (systemic-electronic) totalizator\'s income or profit tax object is the sum of the stakes received in each reporting month, at 7%, declared and paid by the 15th of the next month (consolidated publication 108 had given 5% of the activity\'s income).',
        ]);

        $law1191 = LegalAct::query()->create([
            'country_id' => $georgia->id, 'kind' => ActKind::Law, 'number' => '1191-VIIრს-Xმპ', 'title' => 'On Amendments to the Tax Code of Georgia',
            'issuer' => 'Parliament of Georgia', 'adopted_on' => '2021-12-22', 'published_on' => '2021-12-28', 'effective_on' => '2022-01-01',
            'url' => 'https://matsne.gov.ge/ka/document/view/5316817', 'amends_id' => $code->id,
            'notes' => 'In force from 1 January 2022 (Art. 2). Added 97.9¹ (games of chance in systemic-electronic form: stakes less winnings paid), 97.9² (a dividend deemed paid out of that profit first), 98.3 (that profit at 10%), 135.4 (the calendar month), the monthly declarations of 153, 154.1.ე¹ (the organizer a tax agent on payouts from a player\'s gaming account) and the transitional 309.133 (a dividend out of such net profit of a period before 2022 is a distribution of profit, taxed under 97.10); restated 98.1 (15%, but for 98.2–3); amended 80 and 81 too. The Code\'s amendment list gives it as entry 180.',
        ]);

        $law3902 = LegalAct::query()->create([
            'country_id' => $georgia->id, 'kind' => ActKind::Law, 'number' => '3902-XIIIმს-Xმპ', 'title' => 'On Amendments to the Tax Code of Georgia',
            'issuer' => 'Parliament of Georgia', 'adopted_on' => '2023-12-13', 'published_on' => '2023-12-25', 'effective_on' => '2024-01-01',
            'url' => 'https://matsne.gov.ge/ka/document/view/5997227', 'amends_id' => $code->id,
            'notes' => 'In force from 1 January 2024 (Art. 2). Restated 80.7–8, 81.3¹ (15%), 81.3², 82.1.ძ, 97.9¹ (a gaming hall\'s or online gambling\'s stakes less winnings), 98.1 (15%, but for 98.2 and 98.4), 135.4 (the calendar month) and 154.1.ე; deleted 98.3 (online games of chance, 10%, Law №1191-VIIრს-Xმპ).',
        ]);

        $law4364 = LegalAct::query()->create([
            'country_id' => $georgia->id, 'kind' => ActKind::Law, 'number' => '4364-XIVმს-Xმპ', 'title' => 'On Amendments to the Tax Code of Georgia',
            'issuer' => 'Parliament of Georgia', 'adopted_on' => '2024-06-27', 'published_on' => '2024-07-11', 'effective_on' => '2024-12-01',
            'url' => 'https://matsne.gov.ge/ka/document/view/6206774', 'amends_id' => $code->id,
            'notes' => 'In force from 1 December 2024 (Art. 2). Added 80.7¹, 81.3³ (5%), 82.1.ძ¹, 97.9³ and 98.5 (5%), the part from foreign citizens; restated 80.8, 81.3¹, 97.1, 97.9, 97.9², 98.1, 135.3, 153.1.ა, 153.10–11 and 309.16.',
        ]);

        $law1975 = LegalAct::query()->create([
            'country_id' => $georgia->id, 'kind' => ActKind::Law, 'number' => '1975-VIმს-XIმპ', 'title' => 'On Amendments to the Tax Code of Georgia',
            'issuer' => 'Parliament of Georgia', 'adopted_on' => '2026-12-10', 'published_on' => '2026-12-16', 'effective_on' => '2027-02-01',
            'url' => 'https://matsne.gov.ge/ka/document/view/7068776', 'amends_id' => $code->id,
            'notes' => 'Art. 1, in force from 1 February 2027 (Art. 3; the rest of the law on publication), added 23² (a convertible virtual asset trading platform and its related brokerage company): dividends free of withholding (23².2), 5% on the distribution of the platform\'s or broker\'s profit and the 97.1.ბ–დ outflows (23².3–4), grossed up by 0.95 (23².5), property other than land exempt (23².6); and the transitional 309.148: 23².2 and 23².4 do not reach a dividend out of the net profit received in a reporting period before the status was granted, which is taxed by the general rules, as the Minister of Finance sets. Art. 2: the Government sets the procedure and conditions for granting and revoking the statuses by 1 April 2027. The Code\'s amendment list gives it as entry 249.',
        ]);

        $law1904 = LegalAct::query()->create([
            'country_id' => $georgia->id, 'kind' => ActKind::Law, 'number' => '1904/5-VIმს-XIმპ', 'title' => 'On Amendments to the Tax Code of Georgia',
            'issuer' => 'Parliament of Georgia', 'adopted_on' => '2026-10-28', 'published_on' => '2026-10-30', 'effective_on' => '2026-10-30',
            'url' => 'https://matsne.gov.ge/ka/document/view/7030851', 'amends_id' => $code->id,
            'notes' => 'Part of the package on international gambling tournaments (with Law №1904/1-VIმს-XIმპ, amending the Law on Organizing Lotteries, Gambling and Other Prize Games). Added 8.57 (an international gambling tournament, as that law defines it), 81.3⁴ (an individual\'s income from one, 20%) and 82.1.ძ² (a foreign citizen\'s such income exempt when the prize fund exceeds 3,000,000 GEL), and named the international gambling tournament in 154.1.ე (a casino\'s, as tax agent). In force on publication (its own text, read 2026-12-31 through the web tools; the consolidated publication of 10/12/2026 marks no later start).',
        ]);

        return [$code, ['1904/5-VIმს-XIმპ' => $law1904, '1975-VIმს-XIმპ' => $law1975, '97-Iს' => $law97, '1191-VIIრს-Xმპ' => $law1191, '3902-XIIIმს-Xმპ' => $law3902, '2590-XIმს-Xმპ' => $law2590, '4364-XIVმს-Xმპ' => $law4364, '134-Iმს-XIმპ' => $law134, '1114-IVმს-XIმპ' => $law1114, '4203-XIVმს-Xმპ' => $law4203, '2768-XIმს-Xმპ' => $law2768, '4022-XIIIმს-Xმპ' => $law4022]];
    }

    /** @return array<string, TaxType> by code */
    private function taxTypes(Country $georgia): array
    {
        $taxes = [
            ['income', 'საშემოსავლო გადასახადი', 'Income tax', TaxLevel::National, '6.5.ა', IncomeTax::class],
            ['profit', 'მოგების გადასახადი', 'Profit tax', TaxLevel::National, '6.5.ბ', ProfitTax::class],
            ['vat', 'დამატებული ღირებულების გადასახადი (დღგ)', 'Value added tax (VAT)', TaxLevel::National, '6.5.გ', Vat::class],
            ['excise', 'აქციზი', 'Excise', TaxLevel::National, '6.5.დ', Excise::class],
            ['import', 'იმპორტის გადასახადი', 'Import tax', TaxLevel::National, '6.5.ე', ImportTax::class],
            ['property', 'ქონების გადასახადი', 'Property tax', TaxLevel::Local, '6.6', PropertyTax::class],
        ];

        $made = [];

        foreach ($taxes as [$code, $ka, $en, $level, $article, $engine]) {
            $made[$code] = TaxType::query()->create([
                'country_id' => $georgia->id, 'code' => $code, 'names' => ['ka' => $ka, 'en' => $en],
                'level' => $level, 'engine' => $engine, 'legal_basis' => "Art. $article",
            ]);
        }

        return $made;
    }

    /**
     * resources/law/rates.php — each article to the tax it belongs to.
     *
     * @param array<string, TaxType> $taxes
     * @param array<string, LegalAct> $laws the amending laws ENACTED names, by number
     */
    private function rates(array $taxes, LegalAct $code, array $laws): void
    {
        foreach (require self::LAW . 'rates.php' as $article => $history) {
            $tax = $taxes[$this->taxOfRate((string) $article)];
            ksort($history);
            $first = true;

            foreach ($history as $from => $percent) {
                $values = ['percent' => $percent];
                $by = $laws[self::ENACTED[(string) $article][$from] ?? ''] ?? null;

                if ($percent === null) { // the law deleted the rate from that day
                    TaxRate::inForceFor($tax, (string) $article, $from)?->repeal($from, $by ?? $code);

                    continue;
                }

                $first
                    ? TaxRate::query()->create([...$values, 'tax_type_id' => $tax->id, 'key' => (string) $article, 'article' => (string) $article,
                        'effective_from' => $by ? $from : null, 'legal_act_id' => ($by ?? $code)->id])
                    : TaxRate::amend($tax, (string) $article, $values, from: $from, by: $by ?? $code, article: (string) $article);

                $first = false;
            }
        }

        // Land rates that are one figure rather than a table (204.2.ა, 204.3).
        $land = require self::LAW . 'property.php';
        TaxRate::query()->create(['tax_type_id' => $taxes['property']->id, 'key' => '204.2.ა', 'article' => '204.2.ა', 'name' => 'Non-agricultural land, base',
            'amount' => Money::GEL($land['non_agricultural_per_m2']), 'unit' => 'm²', 'legal_act_id' => $code->id]);
        TaxRate::query()->create(['tax_type_id' => $taxes['property']->id, 'key' => '204.3', 'article' => '204.3', 'name' => 'Natural-resource land, cap',
            'amount' => Money::GEL($land['natural_resource_per_ha']), 'unit' => 'ha', 'legal_act_id' => $code->id]);
    }

    /** Which tax an article in rates.php sets. */
    private function taxOfRate(string $article): string
    {
        $chapter = (float) strtok($article, '.¹²³⁴');

        return match (true) {
            $chapter >= 96 && $chapter < 100, $article === '23.10', $article === '23².4', $article === '309.16', $chapter === 155.0 => 'profit',
            $chapter >= 154 && $chapter < 182 => 'vat',
            $chapter >= 182 && $chapter < 195 => 'excise',
            $chapter >= 195 && $chapter < 200 => 'import',
            $chapter >= 200 && $chapter < 210 => 'property',
            default => 'income',
        };
    }

    /**
     * @param array<string, TaxType> $taxes
     * @param array<string, LegalAct> $laws the amending laws, by number
     */
    private function tables(array $taxes, LegalAct $code, array $laws): void
    {
        $rows = [];
        $later = [];
        $add = function (TaxType $tax, string $table, string $article, string $key, array $values, ?string $from = null, ?LegalAct $by = null) use (&$rows, $code) {
            $rows[] = [
                'tax_type_id' => $tax->id, 'table' => $table, 'key' => $key, 'article' => $article,
                'values' => json_encode($values, JSON_UNESCAPED_UNICODE), 'legal_act_id' => ($by ?? $code)->id,
                'effective_from' => $from, 'created_at' => now(), 'updated_at' => now(),
            ];
        };

        foreach (require self::LAW . 'excise.php' as $prefix => $row) {
            [$unit, $rate, $description] = $row;
            $fixed = ['unit' => $unit, 'description' => $description];

            if (!isset($row['from'])) {
                $add($taxes['excise'], 'excise.188.1', '188.1', (string) $prefix, [...$fixed, 'rate' => (float) $rate]);
                continue;
            }

            // A known history, as for excise_rules.php below.
            $history = $row['from'];
            ksort($history);
            $first = array_key_first($history);
            $by = fn (string $from) => $laws[self::TABLES_ENACTED['excise.188.1'][$from] ?? ''] ?? $code;
            $add($taxes['excise'], 'excise.188.1', '188.1', (string) $prefix, [...$fixed, 'rate' => (float) $history[$first]], $first, $by($first));

            foreach (array_slice($history, 1, preserve_keys: true) as $from => $figure) {
                $later[] = [$taxes['excise'], (string) $prefix, ['table' => 'excise.188.1', 'values' => $figure === null ? null : [...$fixed, 'rate' => (float) $figure]], $from, $by($from), '188.1'];
            }
        }

        foreach (require self::LAW . 'excise_rules.php' as $table => $entries) {
            foreach ($entries as $key => $values) {
                $fixed = array_diff_key($values, ['article' => true, 'from' => true]);

                if (!isset($values['from'])) {
                    $add($taxes['excise'], $table, $values['article'], (string) $key, $fixed);
                    continue;
                }

                // A known history: the first value from its date under its law, the rest amended after.
                $history = $values['from'];
                ksort($history);
                $first = array_key_first($history);
                $by = fn (string $from) => $laws[self::TABLES_ENACTED[$table][$from] ?? ''] ?? $code;
                $add($taxes['excise'], $table, $values['article'], (string) $key, [...$fixed, ...$history[$first]], $first, $by($first));

                foreach (array_slice($history, 1, preserve_keys: true) as $from => $figures) {
                    $later[] = [$taxes['excise'], (string) $key, ['table' => $table, 'values' => $figures === null ? null : [...$fixed, ...$figures]], $from, $by($from), $values['article']];
                }
            }
        }

        $import = require self::LAW . 'import.php';
        foreach ($import['12'] as $hs) {
            $add($taxes['import'], 'import.197.1', '197.1', $hs, ['percent' => 12]);
        }
        foreach ($import['5'] as $hs) {
            $add($taxes['import'], 'import.197.2', '197.2', $hs, ['percent' => 5]);
        }
        foreach ($import['alcohol'] as $hs => [$euro, $measure, $description]) {
            $add($taxes['import'], 'import.197.3', '197.3', (string) $hs, ['euro' => (float) $euro, 'measure' => $measure, 'description' => $description]);
        }
        foreach ($import['exempt'] as $hs) {
            $add($taxes['import'], 'import.199.პ', '199.პ', $hs, ['exempt' => true]);
        }
        foreach ($import['exempt_except'] as $hs) {
            $add($taxes['import'], 'import.199.პ', '199.პ', $hs, ['exempt' => false]);
        }

        $land = require self::LAW . 'property.php';
        foreach (['arable' => '204.1.ა', 'hayfield' => '204.1.ბ', 'pasture' => '204.1.ბ'] as $use => $article) {
            foreach ($land[$use] as $municipality => $gel) {
                $add($taxes['property'], "property.204.1.$use", $article, $municipality, ['gel_per_ha' => (float) $gel]);
            }
        }

        foreach ($land['caps'] as $key => $values) {
            $add($taxes['property'], PropertyCaps::TABLE, $values['article'], (string) $key, array_diff_key($values, ['article' => true]));
        }

        foreach (require self::LAW . 'periods.php' as $table => $entries) {
            $tax = array_search($table, Periods::TABLES, true);
            foreach ($entries as $key => $values) {
                $add($taxes[$tax], $table, $values['article'], (string) $key, array_diff_key($values, ['article' => true]));
            }
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            TableEntry::query()->insert($chunk);
        }

        foreach ($later as [$tax, $key, $values, $from, $by, $article]) {
            if ($values['values'] === null) {
                // A null in the history: the law removed the row from that day.
                $before = date('Y-m-d', strtotime("$from -1 day"));
                TableEntry::inForceFor($tax, $key, $before, ['table' => $values['table']])?->repeal($from, $by);
                continue;
            }

            TableEntry::amend($tax, $key, $values, from: $from, by: $by, article: $article);
        }
    }

    /**
     * resources/law/thresholds.php.
     *
     * @param array<string, TaxType> $taxes
     * @param array<string, LegalAct> $laws the amending laws THRESHOLDS_ENACTED names, by number
     */
    private function thresholds(array $taxes, LegalAct $code, array $laws): void
    {
        foreach (require self::LAW . 'thresholds.php' as $tax => $lines) {
            foreach ($lines as $key => [$article, $history]) {
                ksort($history);
                $first = true;

                foreach ($history as $from => $gel) {
                    $values = ['amount' => Money::GEL($gel), 'name' => self::label($key)];
                    $by = $laws[self::THRESHOLDS_ENACTED[$key][$from] ?? ''] ?? null;

                    $first
                        ? Threshold::query()->create([...$values, 'tax_type_id' => $taxes[$tax]->id, 'key' => $key, 'article' => $article,
                            'effective_from' => $by ? $from : null, 'legal_act_id' => ($by ?? $code)->id])
                        : Threshold::amend($taxes[$tax], $key, $values, from: (string) $from, by: $by ?? $code, article: $article);

                    $first = false;
                }
            }
        }
    }

    /** resources/law/exemptions.php — that each exemption the engine applies exists; its conditions stay in code. @param array<string, TaxType> $taxes */
    private function exemptions(array $taxes, LegalAct $code): void
    {
        $rows = [];

        foreach (require self::LAW . 'exemptions.php' as $tax => $exemptions) {
            foreach ($exemptions as $article => [$name, $withCredit]) {
                $rows[] = [
                    'tax_type_id' => $taxes[$tax]->id, 'key' => (string) $article, 'article' => (string) $article,
                    'name' => mb_substr($name, 0, 255), 'with_credit' => $withCredit, 'legal_act_id' => $code->id,
                    'created_at' => now(), 'updated_at' => now(),
                ];
            }
        }

        Exemption::query()->insert($rows);
    }

    private static function label(string $key): string
    {
        return ucfirst(str_replace('_', ' ', $key));
    }
}
