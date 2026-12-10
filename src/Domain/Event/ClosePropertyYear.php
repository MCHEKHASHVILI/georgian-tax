<?php

declare(strict_types=1);

namespace GeorgianTax\Domain\Event;

use DateTimeImmutable;
use GeorgianTax\Domain\Income\IncomeKind;
use GeorgianTax\Domain\Income\Place;
use GeorgianTax\Domain\Party\Party;
use GeorgianTax\Domain\Party\Status;
use GeorgianTax\Domain\Property\PropertyItem;
use InvalidArgumentException;
use Mchekhashvili\Money\Money;

/**
 * A company's or organization's property tax year, closed in its declaration: by 1 April of the
 * next year it declares the year's property and pays the tax (205.2), less the current payment it
 * made on account by 15 June of the year (205.3, `PayPropertyInstalment`).
 *
 * `$items` are the property items the company held in the year, each assessed as an `OwnProperty`
 * would be. Land is not one of them: the declaration gives land for the current year, not the past
 * one (205.2), and a company pays it by 15 November (205.7) — assess land with `OwnProperty`.
 * `$months` is the part of the year the company existed (205.8).
 *
 * `$currentPaid` is what the company paid on account for the year (205.3–6). `$lastYearTax`, and
 * `$atCurrentRates` where 205.6 was used, are the current payment's figures, as in
 * `PayPropertyInstalment`; with them the close can tell whether 205.5 applies: the year's actual
 * tax does not bear out a 50% reduction, and the current payment was not paid in full.
 *
 * `$bankruptcyOpened` is the day the court's order admitting the insolvency application and opening
 * bankruptcy, under the Law on Rehabilitation and the Collective Satisfaction of Creditors, entered
 * into force (205.10¹). The declarations not yet filed for the periods before the opening — full
 * years, and the part of the opening year up to it — are then due within 15 days of that day, and
 * none is filed for the periods after it. For the opening year, `$items` and `$months` are the
 * caller's figures for that part: the Code does not say here how the part period is counted.
 * 309.57 sets 205.10¹ aside for an electricity distributor (`Status::ElectricityDistributor`): its
 * year is then declared by 1 April as any other.
 *
 * It creates no income, so the other taxes pass it by.
 */
final readonly class ClosePropertyYear implements TaxableEvent
{
    /** @param list<PropertyItem> $items */
    public function __construct(
        public Party $company,
        public int $year,
        public array $items,
        /** 205.8 — months of the year the company existed. */
        public int $months = 12,
        /** 205.3–6 — the current payment made on account of the year. */
        public ?Money $currentPaid = null,
        /** 205.3 — last year's annual tax on property, the current payment in full. */
        public ?Money $lastYearTax = null,
        /** 205.6 — last year's property at this year's rates, when the current payment was made so. */
        public ?Money $atCurrentRates = null,
        /** 205.10¹ — the day the order opening the company's bankruptcy entered into force. */
        public ?DateTimeImmutable $bankruptcyOpened = null,
    ) {
        foreach ($items as $item) {
            if (!$item instanceof PropertyItem) {
                throw new InvalidArgumentException('A property year closes on PropertyItems.');
            }

            if ($item->kind->isLand()) {
                throw new InvalidArgumentException('Land is not part of the year\'s property declaration (205.2, 205.7): assess it with OwnProperty.');
            }
        }

        foreach (['currentPaid' => $currentPaid, 'lastYearTax' => $lastYearTax, 'atCurrentRates' => $atCurrentRates] as $name => $amount) {
            if ($amount?->isNegative()) {
                throw new InvalidArgumentException("A property year's $name cannot be negative.");
            }
        }
    }

    /** The year's holding of $item, as property tax assesses it (201, 202). */
    public function holding(PropertyItem $item): OwnProperty
    {
        return new OwnProperty($this->company, $item, $this->year, $this->months);
    }

    /**
     * 205.10¹ — whether the year began after bankruptcy opened, so no declaration is filed for it.
     * Never for an electricity distributor, for whom 309.57 sets 205.10¹ aside.
     */
    public function afterBankruptcy(): bool
    {
        return $this->bankruptcyOpened !== null && !$this->company->is(Status::ElectricityDistributor)
            && $this->year > (int) $this->bankruptcyOpened->format('Y');
    }

    public function paid(): Money
    {
        return $this->currentPaid ?? Money::GEL(0);
    }

    /** The current payment in full: at this year's rates under 205.6, else last year's tax (205.3). */
    public function fullCurrentPayment(): ?Money
    {
        return $this->atCurrentRates ?? $this->lastYearTax;
    }

    public function recipient(): Party { return $this->company; }
    public function payer(): ?Party { return null; }
    public function kind(): IncomeKind { return IncomeKind::Other; }
    public function income(): Money { return Money::GEL(0); }
    /** 202.8 — the property is taxed at the rates in force on 31 December of the year. */
    public function date(): DateTimeImmutable { return new DateTimeImmutable("{$this->year}-12-31"); }
    public function place(): Place { return Place::georgia(); }
}
