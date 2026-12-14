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
 * A non-resident company without a Georgian PE closing a calendar year in which it had Georgian-source
 * income that 97.4 sets aside from withholding under 134 — the event its profit tax looks at:
 *
 *   NonResidentIncome::PropertySales  97.5–6  income from selling property: a resident legal person's
 *                                             shares or a partner's share, 8.21 assets, 104.1.ლ–მ
 *                                             property, or other property
 *   NonResidentIncome::Rent           97.11   rent for property paid by someone who is not a 154.1 tax agent
 *
 * Either way the company is taxed on the year's gross income from a Georgian source less the deductions
 * connected with earning that income, at 15% (98.1), and declares by 1 April of the next year (153.1.გ).
 * Each part names its own income and the deductions connected with it, so a company with both closes
 * the year with one event for each.
 *
 * The figures are the caller's: the gross income and its deductions (Chapter XV) are not computed here,
 * nor is which of the year's Georgian-source income the part reaches — rent withheld at source by a tax
 * agent under 134.1.ე is taxed there. `$lossesCarried` is an earlier year's excess of deductions over
 * gross income still within its 5-year term (121.4, a legal person's) or 10 years chosen under 122;
 * which years are still open, and how they are shared between two events of one year, is for the caller.
 * `$currentPayments` are the 155.1 instalments paid during the year, credited against its tax (155.6);
 * with both parts, give them on one of the two events.
 *
 * It creates no income, so the other taxes pass it by.
 */
final readonly class CloseNonResidentYear implements TaxableEvent
{
    public function __construct(
        public Party $company,
        public int $year,
        /** Which part of Art. 97 the year's income falls under (97.5 or 97.11). */
        public NonResidentIncome $object,
        /** The year's gross income from a Georgian source under that part. */
        public Money $grossIncome,
        /** The deductions connected with earning it (Chapter XV). */
        public Money $deductions,
        /** Earlier years' losses still carried forward (121.4, 122). */
        public ?Money $lossesCarried = null,
        /** Current payments made for the year (155.1, 155.6). */
        public ?Money $currentPayments = null,
    ) {
        foreach (['grossIncome' => $grossIncome, 'deductions' => $deductions, 'lossesCarried' => $lossesCarried, 'currentPayments' => $currentPayments] as $name => $amount) {
            if ($amount?->isNegative()) {
                throw new InvalidArgumentException("A year's $name cannot be negative.");
            }
        }
    }

    public function losses(): Money
    {
        return $this->lossesCarried ?? Money::zero($this->grossIncome->currency);
    }

    public function paid(): Money
    {
        return $this->currentPayments ?? Money::zero($this->grossIncome->currency);
    }

    public function recipient(): Party { return $this->company; }
    public function payer(): ?Party { return null; }
    public function kind(): IncomeKind { return IncomeKind::Other; }
    public function income(): Money { return Money::GEL(0); }
    public function date(): DateTimeImmutable { return new DateTimeImmutable("{$this->year}-12-31"); }
    public function place(): Place { return Place::georgia(); }
}
