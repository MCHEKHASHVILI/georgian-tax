<?php

declare(strict_types=1);

namespace GeorgianTax\ProfitTax;

use GeorgianTax\Engine\Deadline;
use GeorgianTax\Domain\Event\TaxableEvent;
use Mchekhashvili\Money\Money;
use GeorgianTax\Domain\Party\Party;
use GeorgianTax\Domain\Party\PartyKind;
use GeorgianTax\Domain\Party\Status;
use Mchekhashvili\TaxLegislation\Engine\Outcome\Collection;
use Mchekhashvili\TaxLegislation\Engine\Outcome\Exempt;
use Mchekhashvili\TaxLegislation\Engine\Outcome\NotTaxable;
use Mchekhashvili\TaxLegislation\Engine\Outcome\Taxable;
use Mchekhashvili\TaxLegislation\Engine\Outcome\Unresolved;
use Mchekhashvili\TaxLegislation\Law\Citation;
use GeorgianTax\Ledger\CompanyBooks;
use GeorgianTax\Ledger\YearToDate;
use Mchekhashvili\TaxLegislation\Rate;
use Mchekhashvili\TaxLegislation\Rates\RateTable;
use OutOfBoundsException;

/**
 * The subject of the profit tax pipeline: value leaving a company. Georgia taxes profit when it is
 * distributed, not when it is earned (the Estonian model), so the company *paying* is the taxpayer.
 * IdentifyOutflow fills in the company, the kind and the amount.
 */
final readonly class Outflow
{
    public const TAX = 'profit';

    public const VIRTUAL_ASSET_NOTE = '23².4 reaches the profit of administering the platform or of the brokerage 23² permits, and the outflows of that activity; an outflow of any other activity is the caller\'s to keep apart.';

    public function __construct(
        public TaxableEvent $event,
        public YearToDate $ledger,
        public RateTable $rates,
        public CompanyBooks $books,
        public ?Party $company = null,
        public ?OutflowKind $kind = null,
        public ?Money $amount = null,
    ) {}

    public function as(Party $company, OutflowKind $kind, Money $amount): self
    {
        return new self($this->event, $this->ledger, $this->rates, $this->books, $company, $kind, $amount);
    }

    public function year(): int
    {
        return (int) $this->event->date()->format('Y');
    }

    /** A profit tax rate or share as it stood on the event's day (resources/law/rates.php or the database). */
    public function rate(string $article): Rate
    {
        return $this->rates->rate($article, $this->event->date());
    }

    /**
     * '23².4' when the company is a convertible virtual asset trading platform or its related broker
     * (23².1) and 23².4 is in force on the event's day (from 1 February 2027); null otherwise.
     */
    public function virtualAssetRate(): ?string
    {
        if ($this->company === null || !($this->company->is(Status::VirtualAssetPlatform) || $this->company->is(Status::VirtualAssetBroker))) {
            return null;
        }

        try {
            $this->rate('23².4');
        } catch (OutOfBoundsException) {
            return null;
        }

        return '23².4';
    }

    public function isOrganization(): bool
    {
        return $this->company?->kind === PartyKind::Organization;
    }

    /**
     * Tax the outflow: the amount paid out is net of tax, so the base is grossed up — divided by
     * 0.85 at 15% (97.10), by 0.95 at the international company's 5% (23.11) and a virtual asset
     * platform's (23².5).
     *
     * @param list<string> $notes
     */
    public function taxed(object $basis, string $rateArticle, ?Money $amount = null, array $notes = []): Taxable
    {
        $rate = $this->rates->rate($rateArticle, $this->event->date());
        $paid = $amount ?? $this->amount;
        $base = $paid->dividedBy((100 - $rate->percent) / 100);
        $collection = Collection::MonthlyDeclaration;

        return new Taxable(
            self::TAX, self::cite($basis), $this->company, $base, $rate, $base->percent($rate->percent),
            $collection, null, Deadline::of($collection, $this->event->date()),
            ["$paid paid out, grossed up to $base (÷ " . ((100 - $rate->percent) / 100) . ').', ...$notes],
        );
    }

    public function exempt(object $basis, string $reason): Exempt
    {
        return new Exempt(self::TAX, self::cite($basis), $reason);
    }

    public function notTaxable(object $basis, string $reason): NotTaxable
    {
        return new NotTaxable(self::TAX, self::cite($basis), $reason);
    }

    public function unresolved(object $basis, string $reason): Unresolved
    {
        return new Unresolved(self::TAX, self::cite($basis), $reason);
    }

    private static function cite(object $basis): Citation
    {
        return $basis instanceof Citation ? $basis : Citation::of($basis);
    }
}
