<?php

declare(strict_types=1);

namespace GeorgianTax\ProfitTax\Rule;

use GeorgianTax\Domain\Event\Pay;
use GeorgianTax\Domain\Income\IncomeKind;
use GeorgianTax\Domain\Income\PreStatusProfit;
use GeorgianTax\Domain\Party\Status;
use Mchekhashvili\TaxLegislation\Engine\Outcome\Outcome;
use Mchekhashvili\TaxLegislation\Law\Article;
use Mchekhashvili\TaxLegislation\Law\Citation;
use GeorgianTax\ProfitTax\Outflow;
use GeorgianTax\ProfitTax\OutflowKind;

/**
 * A convertible virtual asset trading platform (23².1.ა) and the broker related to it (23².1.ბ) pay
 * 5% on the distribution of the profit of administering the platform or of the brokerage 23² permits,
 * and on the 97.1.ბ–დ outflows of that activity (23².3–4), grossed up by 0.95 (23².5); its dividends
 * are free of withholding at the partner's end (23².2). From 1 February 2027 (Law №1975-VIმს-XIმპ):
 * before then, or with no 23².4 in force on the day, such a company is taxed as any other (98.1).
 * Representation over the limit (97.1.დ) is RepresentationOverLimit's, at the same rate.
 *
 * 309.148 (the same law): 23².2 and 23².4 do not reach a dividend out of the net profit received in a
 * reporting period before the status was granted, which is taxed by the general rules — here 98.1, grossed
 * up by 0.85. The profit's period and the status's day are the caller's (`Pay::$profitYear`,
 * `$profitMonth`, `Party::$statusSince`); without them the dividend is taken to be of the regime's profit.
 * The period the status was granted in, after its first day, is Unresolved (`PreStatusProfit`).
 */
#[Article('23².4', 'Convertible virtual asset trading platform')]
final class VirtualAssetPlatform implements Rule
{
    public function assess(Outflow $o): ?Outcome
    {
        if ($o->kind === OutflowKind::Representation || ($article = $o->virtualAssetRate()) === null) {
            return null;
        }

        $event = $o->event;

        if ($event instanceof Pay && $event->for === IncomeKind::Dividend) {
            $cite = new Citation('309.148', 'Dividend out of profit before the status');
            $period = PreStatusProfit::period($event);

            switch (PreStatusProfit::of($event, Status::VirtualAssetPlatform, Status::VirtualAssetBroker)) {
                case PreStatusProfit::Before:
                    return $o->taxed($cite, '98.1', notes: [
                        "The dividend is paid out of the net profit of $period, before the status was granted: 23².4 does not reach it (309.148), so it is taxed by the general rules (98.1).",
                    ]);
                case PreStatusProfit::GrantPeriod:
                    return $o->unresolved($cite, "The dividend is paid out of the profit of $period, the period the status was granted in: 309.148 sets aside the profit of a reporting period before the status, and the Code does not say how that period's profit is split.");
                default:
            }
        }

        return $o->taxed($this, $article, notes: [Outflow::VIRTUAL_ASSET_NOTE]);
    }
}
