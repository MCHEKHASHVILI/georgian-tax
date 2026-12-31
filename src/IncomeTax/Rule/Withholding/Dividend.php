<?php

declare(strict_types=1);

namespace GeorgianTax\IncomeTax\Rule\Withholding;

use GeorgianTax\Domain\Income\IncomeKind;
use GeorgianTax\Domain\Income\PreStatusProfit;
use GeorgianTax\Domain\Party\Status;
use Mchekhashvili\TaxLegislation\Law\Citation;
use Mchekhashvili\TaxLegislation\Engine\Outcome\Outcome;
use GeorgianTax\IncomeTax\Assessment;
use GeorgianTax\IncomeTax\Rule\Rule;
use Mchekhashvili\TaxLegislation\Law\Article;

/**
 * To individuals, non-profits and non-resident companies alike (134.1.ა points here). Final tax (130.3).
 * A virtual asset trading platform's or its broker's dividend out of the net profit of a reporting period
 * before the status was granted is withheld too, 23².2 set aside (309.148, Law №1975-VIმს-XIმპ, from
 * 1 February 2027); out of the profit of the period the status was granted in, after its first day, it is
 * Unresolved, as the Code does not say how that period's profit is split (`PreStatusProfit`).
 */
#[Article('130.1', 'Dividend')]
final class Dividend implements Rule
{
    /** The day 23² and 309.148 take effect (Law №1975-VIმს-XIმპ of 10.12.2026). */
    private const string VIRTUAL_ASSETS_FROM = '2027-02-01';

    public function assess(Assessment $a): ?Outcome
    {
        if (!$a->is(IncomeKind::Dividend)) {
            return null;
        }

        $pay = $a->payment();

        if ($pay !== null && ($a->payerIs(Status::VirtualAssetPlatform) || $a->payerIs(Status::VirtualAssetBroker)) && !$a->before(self::VIRTUAL_ASSETS_FROM)) {
            $period = PreStatusProfit::period($pay);

            switch (PreStatusProfit::of($pay, Status::VirtualAssetPlatform, Status::VirtualAssetBroker)) {
                case PreStatusProfit::Before:
                    return $a->withheld($this, '130.1', [
                        "Out of the net profit of $period, before the status was granted: 23².2 does not reach it (309.148), so it is taxed by the general rules.",
                    ]);
                case PreStatusProfit::GrantPeriod:
                    return $a->unresolved(new Citation('309.148', 'Dividend out of profit before the status'), "The dividend is paid out of the profit of $period, the period the status was granted in: 309.148 sets aside the profit of a reporting period before the status, and the Code does not say how that period's profit is split.");
                default:
            }
        }

        return $a->withheld($this, '130.1');
    }
}
