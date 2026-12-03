<?php

declare(strict_types=1);

namespace GeorgianTax\Domain\Event;

/**
 * The Georgian-source income of a non-resident company without a Georgian PE that is not withheld
 * at source under 134 but taxed on the calendar year (97.4 sets 97.5–6 and 97.11 aside): the year's
 * gross income less the deductions connected with earning it, a `CloseNonResidentYear` event.
 */
enum NonResidentIncome
{
    /**
     * ქონების რეალიზაცია — 97.5, the property of 97.6: a resident legal person's ordinary shares or a
     * partner's share (ა), the assets of 8.21 (ბ), the property of 104.1.ლ–მ (გ), other property (დ).
     */
    case PropertySales;
    /** ქონების იჯარა/გაქირავება — 97.11: rent paid by someone who is not a 154.1 tax agent. */
    case Rent;

    /** The part of Art. 97 that makes it the object. */
    public function article(): string
    {
        return match ($this) {
            self::PropertySales => '97.5',
            self::Rent => '97.11',
        };
    }

    public function describe(): string
    {
        return match ($this) {
            self::PropertySales => 'income from selling property',
            self::Rent => 'rent from non-agents',
        };
    }
}
