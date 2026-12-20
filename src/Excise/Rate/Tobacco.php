<?php

declare(strict_types=1);

namespace GeorgianTax\Excise\Rate;

use Mchekhashvili\Money\Money;
use Mchekhashvili\TaxLegislation\Engine\Outcome\Outcome;
use GeorgianTax\Excise\Duty;
use GeorgianTax\Excise\ExciseRules;
use Mchekhashvili\TaxLegislation\Law\Article;
use Mchekhashvili\TaxLegislation\Law\Citation;

/**
 * Cigarettes, cigarillos and heated tobacco: a specific rate per 20 plus a share of the retail
 * price set each December for the next year (188.1¹):
 *   cigarettes (2402 20)                2.75 per 20 + 20%  — local quota cigarettes 1.30 + 15%
 *   cigarillos (2402 10 000 02)         2.40 per 20 + 30%
 *   heated tobacco, capsules (2404 11)  2.70 per 20 + 20%
 * (from 1 January 2026, Law №1114-IVმს-XIმპ; in 2025, under Law №134-Iმს-XIმპ, cigarettes 1.90,
 * heated tobacco 1.85 and cigarillos 2.40 per 20, each + 30%, and no local quota; in 2024,
 * cigarettes and heated tobacco 1.70 and cigarillos 2.20 per 20, each + 30%; from 15 July 2020,
 * where the reading starts, the same, but cigarillos had no share of the retail price until Law
 * №2768-XIმს-Xმპ added 188.1¹.გ from 18 April 2023 — they were taxed at the 188.1 table's rate
 * alone, cited as 188.1).
 * Until Law №4022-XIIIმს-Xმპ renumbered the table from 26 January 2024, heated tobacco was
 * 2403 99 900 01 (capsules and the like) and 2403 99 900 02 (non-combustion sticks): the
 * `heated_2403` row; from that day those codes are left to the table (2403, by weight).
 * Quantity is counted in sticks; the rate applies per 20. The specific rate (from the 188.1 table)
 * and the share are one row each of ExciseRules::TOBACCO. Such goods are excise goods whatever the
 * day (188.1), so a day with no row in force — before 15 July 2020, whose rates are not recorded
 * here — is Unresolved rather than untaxed. Local quota cigarettes on a day 188.1¹.ა¹ is not in
 * force (before 2026) are cigarettes like any other, at 188.1¹.ა.
 */
#[Article('188.1¹', 'Cigarettes, cigarillos and heated tobacco')]
final class Tobacco implements RateRule
{
    public function levy(Duty $d): ?Outcome
    {
        $c = $d->commodity;

        [$article, $key, $label] = match (true) {
            $c->startsWith('240220') && $c->localQuotaCigarettes => ['188.1¹.ა¹', 'local_quota', 'Local quota cigarettes'],
            $c->startsWith('240220') => ['188.1¹.ა', 'cigarettes', 'Cigarettes'],
            $c->startsWith('24021000002') => ['188.1¹.გ', 'cigarillos', 'Cigarillos'],
            $c->startsWith('240411') => ['188.1¹.ბ', 'heated', 'Heated tobacco'],
            $c->startsWith('24039990001') || $c->startsWith('24039990002') => ['188.1¹.ბ', 'heated_2403', 'Heated tobacco'],
            default => [null, null, ''],
        };

        if ($article === null) {
            return null;
        }

        // 2403 99 900 01/02 are heated tobacco only until Law №4022 renumbered them: from then the
        // table's 2403 row (by weight) has them; before 15 July 2020 that row is not recorded either,
        // so TableRate answers Unresolved.
        if ($key === 'heated_2403' && $d->rules->rate(ExciseRules::TOBACCO, $key) === null) {
            return null;
        }

        $notes = [];
        if ($key === 'local_quota' && $d->rules->rate(ExciseRules::TOBACCO, $key) === null) {
            [$article, $key, $label] = ['188.1¹.ა', 'cigarettes', 'Cigarettes'];
            $notes[] = "No local quota rate (188.1¹.ა¹) in force on {$d->event->date()->format('Y-m-d')}: taxed as other cigarettes.";
        }

        $perTwenty = $d->rules->rate(ExciseRules::TOBACCO, $key);
        $percent = $d->rules->percent(ExciseRules::TOBACCO, $key);

        if ($perTwenty === null || $percent === null) {
            return $d->unresolved(new Citation($article), "No excise rate for " . strtolower($label)
                . " is recorded in force on {$d->event->date()->format('Y-m-d')}: the 188.1 table's rate per 20 and 188.1¹'s share of the retail price that day are not at hand.");
        }

        if ($percent == 0.0) {
            // No share of the retail price in force (cigarillos before 188.1¹.გ): the table's rate alone.
            return $d->levied(new Citation('188.1', $label), $c->quantity / 20, 'packs of 20', $perTwenty, null, [
                ...$notes,
                "No share of the retail price under 188.1¹ on {$d->event->date()->format('Y-m-d')}: the 188.1 table's rate alone.",
            ]);
        }

        if ($c->retailPricePer20 === null) {
            return $d->notTaxable(new Citation($article), "$label need a retail price per 20 to compute the ad-valorem part.");
        }

        $share = $percent / 100;
        $packs = $c->quantity / 20;
        $adValorem = Money::GEL($packs * $c->retailPricePer20 * $share);

        return $d->levied(new Citation($article, $label), $packs, 'packs of 20', $perTwenty, $adValorem, [
            ...$notes,
            "Plus {$share}× the retail price of {$c->retailPricePer20} GEL per 20: $adValorem.",
        ]);
    }
}
