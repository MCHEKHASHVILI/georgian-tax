<?php

declare(strict_types=1);

namespace GeorgianTax\Vat\Rule;

use GeorgianTax\Domain\Party\Status;
use Mchekhashvili\TaxLegislation\Engine\Outcome\Collection;
use Mchekhashvili\TaxLegislation\Engine\Outcome\Outcome;
use Mchekhashvili\TaxLegislation\Law\Article;
use Mchekhashvili\TaxLegislation\Law\Citation;
use GeorgianTax\Vat\Supply;

/**
 * Collateral passing into the creditor's ownership (161.1.ბ): the creditor is the tax agent (161.2.ბ)
 * and charges the VAT on the goods' market price without VAT (161.3.ბ). A creditor registered as a
 * VAT payer does not charge it, and is deemed to have credited as much (161.5). Exempt goods reach
 * here only as their exemption (161.6.ა). How and when it is paid the Minister of Finance's order
 * sets (161.4), which `docs/law` does not hold: the due date given is the 15th of the next month,
 * the Code's day for a reverse charge (168.4).
 */
#[Article('161.1.ბ', 'Reverse charge')]
final class CollateralReverseCharge implements Rule
{
    public function assess(Supply $s): ?Outcome
    {
        $creditor = $s->customer();

        if ($s->collateral() === null || $creditor === null) {
            return null;
        }

        if ($creditor->is(Status::VatPayer)) {
            return $s->notTaxable(new Citation('161.5', 'Reverse charge'), "{$creditor->id}, a registered VAT payer, does not charge VAT on the collateral it took over, and is deemed to have credited as much.");
        }

        return $s->charged($this, Collection::ReverseCharge, [
            "{$creditor->id} took the collateral over and charges the VAT (161.2.ბ) on its market price without VAT (161.3.ბ).",
            "The procedure and the day of payment are the Minister of Finance's order's (161.4), which is not modelled: the due date shown is the 15th of the next month (168.4).",
        ], $creditor);
    }
}
