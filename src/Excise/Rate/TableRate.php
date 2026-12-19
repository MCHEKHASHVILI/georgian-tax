<?php

declare(strict_types=1);

namespace GeorgianTax\Excise\Rate;

use Mchekhashvili\TaxLegislation\Engine\Outcome\Outcome;
use GeorgianTax\Excise\Duty;
use Mchekhashvili\TaxLegislation\Law\Article;
use Mchekhashvili\TaxLegislation\Law\Citation;

/**
 * Everything else in the Art. 188.1 table — fuels, gases, tobacco by weight — from resources/law/excise.php.
 * Goods IdentifyOperation found to be excise goods with no row in force on the day (tobacco by weight,
 * cigars and nicotine liquids before the history recorded here) are Unresolved rather than untaxed.
 */
#[Article('188.1', 'Excise rate table')]
final class TableRate implements RateRule
{
    public function levy(Duty $d): ?Outcome
    {
        $row = $d->table->find($d->commodity);

        return $row === null
            ? $d->unresolved(new Citation('188.1'), "No row of the 188.1 table for HS {$d->commodity->hsCode} is recorded in force on {$d->event->date()->format('Y-m-d')}: the rate that day is not at hand.")
            : $d->levied(new Citation('188.1', $row['description']), $d->commodity->quantity, $row['unit'], $row['rate']);
    }
}
