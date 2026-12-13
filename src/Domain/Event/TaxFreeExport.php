<?php

declare(strict_types=1);

namespace GeorgianTax\Domain\Event;

use DateTimeImmutable;
use GeorgianTax\Domain\Income\IncomeKind;
use GeorgianTax\Domain\Income\Place;
use GeorgianTax\Domain\Party\Party;
use GeorgianTax\Domain\Period;
use InvalidArgumentException;
use Mchekhashvili\Money\Money;

/**
 * A citizen of a foreign country takes goods bought in Georgia out of Georgia's territory, and asks
 * for the VAT paid on them back (181.5). One event per receipt: `$purchase` is the purchase the
 * receipt records — the seller, the foreign citizen as buyer, the price without VAT and the day —
 * so VAT works out what was charged on it and answers with its refund, a negative `Levied`; or,
 * when the receipt's VAT is known, `$vatPaid` is refunded instead.
 *
 * 181.6 sets the conditions: a special receipt issued by an authorized seller (ა, `$specialReceipt`),
 * the goods taken out within 3 months of their purchase (ბ, `$exportedOn`), and the receipt's goods
 * worth more than 200 GEL without VAT (ბ). Which sellers are authorized, which goods are left out,
 * and the refund's procedure are the Minister of Finance's (181.7), not in `docs/law`: whether the
 * seller is authorized is in `$specialReceipt`, and goods on the Minister's list are the caller's to
 * flag (`$excludedByMinister`). Income, profit, excise, import and property tax find nothing to charge.
 */
final readonly class TaxFreeExport implements TaxableEvent
{
    /**
     * 181.6.ბ — months from the purchase in which the goods must leave Georgia, as consolidated. VAT
     * reads the period in force on the export day from the law (`vat.periods`), so an amendment
     * changes it without code.
     */
    public const MONTHS = 3;

    public function __construct(
        public Sell $purchase,
        /** The day the goods left Georgia's territory. */
        public DateTimeImmutable $exportedOn,
        /** 181.6.ა — the purchase has a special receipt issued by an authorized seller. */
        public bool $specialReceipt = true,
        /** 181.7 — the goods are on the Minister of Finance's list of goods 181.5–6 do not reach. */
        public bool $excludedByMinister = false,
        /** The VAT the receipt shows was paid, if known; otherwise worked out from `$purchase`. */
        public ?Money $vatPaid = null,
    ) {
        if ($exportedOn->setTime(0, 0) < $purchase->on->setTime(0, 0)) {
            throw new InvalidArgumentException('Goods cannot be taken out of Georgia before they were bought.');
        }

        if ($vatPaid?->isNegative()) {
            throw new InvalidArgumentException('The VAT paid on goods cannot be negative.');
        }
    }

    /** The foreign citizen who bought the goods and takes them out. */
    public function shopper(): Party
    {
        return $this->purchase->buyer;
    }

    /**
     * The last day the goods may leave Georgia: the period (3 months unless given) counted from the
     * day after the purchase (3.2), ending on the corresponding day of its last month (3.4). Not
     * modelled: moving a last day that is not a working day to the next working day (3.6).
     */
    public function lastDay(?Period $period = null): DateTimeImmutable
    {
        return ($period ?? new Period(self::MONTHS, 'months'))->after($this->purchase->on);
    }

    public function inTime(?Period $period = null): bool
    {
        return $this->exportedOn->setTime(0, 0) <= $this->lastDay($period);
    }

    public function recipient(): Party { return $this->shopper(); }
    public function payer(): ?Party { return null; }
    public function kind(): IncomeKind { return IncomeKind::Other; }
    public function income(): Money { return Money::GEL(0); }
    public function date(): DateTimeImmutable { return $this->exportedOn; }
    public function place(): Place { return Place::georgia(); }
}
