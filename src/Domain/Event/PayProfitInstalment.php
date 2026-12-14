<?php

declare(strict_types=1);

namespace GeorgianTax\Domain\Event;

use DateTimeImmutable;
use GeorgianTax\Domain\Income\IncomeKind;
use GeorgianTax\Domain\Income\Place;
use GeorgianTax\Domain\Party\Party;
use InvalidArgumentException;
use Mchekhashvili\Money\Money;

/**
 * One of a company's four current payments (მიმდინარე გადასახდელი) of profit tax for a tax year,
 * where the year is its reporting period: a quarter of the past year's annual tax, each by the 15th
 * of May, July, September and December (155.1.ა–დ). It is paid on account of the year's own tax,
 * which is credited with it (155.6) and declared by 1 April of the next — not a tax on top of it.
 *
 * Profit tax has a yearly object for a bank, credit union, microfinance organization or lender
 * (97.12, `CloseYear`) and for a non-resident company's property sales or rent from non-agents (97.5,
 * 97.11, `CloseNonResidentYear`); other companies are taxed month by month on what they pay out, and
 * make no current payment.
 *
 * `$lastYearTax` is the past year's annual profit tax, as declared — the caller's figure; for a
 * non-resident company with both of 97.5's and 97.11's objects, the two years' tax together.
 *
 * The Code's exceptions:
 *   155.2  no taxable profit in the past year: no current payments — `$lastYearTax` zero
 *   155.3  the year's expected taxable profit, reliefs included, is at least 50% below the past year's,
 *          and the tax authority was told before the payment fell due: the payment may be reduced, or
 *          not paid at all — `$lastYearProfit`, `$expectedProfit`, `$notifiedOn`, and `$reducedTo` the
 *          amount chosen (none: nothing paid)
 *   155.5  the rate changed from the previous period: the payments may be worked out from the past
 *          year's taxable profit at the year's rate — `$atCurrentRate`, that annual tax, the caller's
 *          figure
 *
 * It creates no income, so the other taxes pass it by.
 */
final readonly class PayProfitInstalment implements TaxableEvent
{
    /** 155.1.ა–დ — the four current payments fall due by these days of the tax year. */
    public const DUE = [1 => '05-15', 2 => '07-15', 3 => '09-15', 4 => '12-15'];

    public function __construct(
        public Party $company,
        public int $year,
        /** Which of the year's four payments, 1 (15 May) to 4 (15 December) (155.1.ა–დ). */
        public int $instalment,
        /** The past year's annual profit tax (155.1). */
        public Money $lastYearTax,
        /** 155.3 — the past year's taxable profit. */
        public ?Money $lastYearProfit = null,
        /** 155.3 — the year's expected taxable profit, reliefs included. */
        public ?Money $expectedProfit = null,
        /** 155.3 — when the tax authority was told of the expected fall. */
        public ?DateTimeImmutable $notifiedOn = null,
        /** 155.3 — what the company chose to pay instead, if anything. */
        public ?Money $reducedTo = null,
        /** 155.5 — the past year's taxable profit taxed at this year's rate: the annual figure the payments are a quarter of. */
        public ?Money $atCurrentRate = null,
    ) {
        if (!isset(self::DUE[$instalment])) {
            throw new InvalidArgumentException("A year has four current payments (155.1.ა–დ); there is no payment $instalment.");
        }

        $amounts = ['lastYearTax' => $lastYearTax, 'lastYearProfit' => $lastYearProfit, 'expectedProfit' => $expectedProfit, 'reducedTo' => $reducedTo, 'atCurrentRate' => $atCurrentRate];

        foreach ($amounts as $name => $amount) {
            if ($amount?->isNegative()) {
                throw new InvalidArgumentException("A current payment's $name cannot be negative.");
            }
        }

        if (($expectedProfit === null) !== ($lastYearProfit === null)) {
            throw new InvalidArgumentException('155.3 compares the expected profit with the past year\'s: give both, or neither.');
        }
    }

    /** 155.1 — the day this payment falls due. */
    public function dueOn(): DateTimeImmutable
    {
        return new DateTimeImmutable("{$this->year}-" . self::DUE[$this->instalment]);
    }

    public function recipient(): Party { return $this->company; }
    public function payer(): ?Party { return null; }
    public function kind(): IncomeKind { return IncomeKind::Other; }
    public function income(): Money { return Money::GEL(0); }
    /** 155.1 — the payment's due day. */
    public function date(): DateTimeImmutable { return $this->dueOn(); }
    public function place(): Place { return Place::georgia(); }
}
