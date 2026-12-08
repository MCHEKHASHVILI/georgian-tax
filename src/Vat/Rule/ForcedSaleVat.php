<?php

declare(strict_types=1);

namespace GeorgianTax\Vat\Rule;

use Mchekhashvili\TaxLegislation\Engine\Outcome\Collection;
use Mchekhashvili\TaxLegislation\Engine\Outcome\Outcome;
use Mchekhashvili\TaxLegislation\Law\Article;
use Mchekhashvili\TaxLegislation\Law\Citation;
use GeorgianTax\Vat\Supply;

/**
 * A forced sale (161¹.1–2): the owner owes the VAT, and the person carrying out the sale pays it
 * into the budget in the owner's name, out of a price that includes it (161¹.3.ა). A VAT-payer buyer
 * credits it on the document of the purchase that states the price and the VAT in it (176.1.დ).
 * How and when it is paid the Minister of Finance's order sets (161¹.4), which `docs/law` does not
 * hold: the due date given is the 15th of the next month, the Code's day for VAT (168.1, 168.4).
 */
#[Article('161¹', 'VAT in particular cases')]
final class ForcedSaleVat implements Rule
{
    public function assess(Supply $s): ?Outcome
    {
        $forced = $s->forcedSale();

        if ($forced === null) {
            return null;
        }

        return $s->charged(new Citation($forced->kind->article(), 'VAT in particular cases'), Collection::WithheldAtSource, [
            'The price includes the VAT (161¹.3.ა); no exemption of the Code applies (161¹.3.ბ).',
            "{$forced->by->id} pays it in the owner's name.",
            "The procedure and the day of payment are the Minister of Finance's order's (161¹.4), which is not modelled: the due date shown is the 15th of the next month (168.1).",
        ], $forced->by);
    }
}
