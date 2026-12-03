<?php

declare(strict_types=1);

namespace GeorgianTax\IncomeTax\Rule\NonResident;

use GeorgianTax\Domain\Event\Sell;
use GeorgianTax\Domain\Party\PartyKind;
use GeorgianTax\IncomeTax\Assessment;
use GeorgianTax\IncomeTax\Rule\Rule;
use Mchekhashvili\TaxLegislation\Engine\Outcome\Outcome;
use Mchekhashvili\TaxLegislation\Law\Article;

/**
 * A non-resident company without a Georgian PE selling property — a resident legal person's shares or
 * a partner's share, 8.21 assets, 104.1.ლ–მ property, or other property (97.6) — is not taxed at source
 * under 134 (97.4 sets 97.5–6 aside): it pays profit tax on the year's Georgian-source income from such
 * sales less the deductions connected with it (97.5), which a `CloseNonResidentYear` event assesses.
 *
 * A sale whose proceeds a broker pays out (154.1.ლ) is left as it was (134.1.ე): whether a broker
 * withholds on a non-resident company's securities beside 97.5 is not settled here.
 */
#[Article('97.5', "Non-resident company's income from selling property")]
final class NonResidentCompanyPropertySale implements Rule
{
    public function assess(Assessment $a): ?Outcome
    {
        if (!$a->event instanceof Sell || $a->event->broker !== null
            || $a->taxpayer()->kind !== PartyKind::Company || !$a->taxpayer()->isNonResidentWithoutPE()) {
            return null;
        }

        return $a->notTaxable($this, 'Income a non-resident company gets from selling property (97.6) is not taxed at source (97.4); the company pays profit tax on the year\'s Georgian-source income from such sales less deductions (97.5).');
    }
}
