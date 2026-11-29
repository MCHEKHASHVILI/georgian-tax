<?php

declare(strict_types=1);

namespace GeorgianTax\PropertyTax\Stage;

use Closure;
use GeorgianTax\Domain\Event\ClosePropertyYear;
use GeorgianTax\Domain\Party\PartyKind;
use GeorgianTax\Domain\Property\PropertyItem;
use GeorgianTax\Engine\Deadline;
use GeorgianTax\PropertyTax\Holding;
use Mchekhashvili\Money\Money;
use Mchekhashvili\TaxLegislation\Engine\Outcome\Collection;
use Mchekhashvili\TaxLegislation\Engine\Outcome\Levied;
use Mchekhashvili\TaxLegislation\Engine\Outcome\Outcome;
use Mchekhashvili\TaxLegislation\Engine\Outcome\Unresolved;
use Mchekhashvili\TaxLegislation\Law\Article;
use Mchekhashvili\TaxLegislation\Law\Citation;
use Mchekhashvili\TaxLegislation\Rates\RateTable;
use OutOfBoundsException;

/**
 * A company's or organization's property year in its declaration (205.2): each item of the year is
 * assessed as its `OwnProperty` would be, through the stages after this one, and their tax is the
 * year's tax. The current payment made on account of it by 15 June (205.3) is credited, and the
 * outcome is what is left: a `Levied` of one declaration balance, due by 1 April of the next year —
 * negative when the current payment was more than the year's tax. So the 15 June payment and the
 * balance add up to the year's tax, and the items' own `OwnProperty` outcomes are not booked beside
 * them; the notes show each item.
 *
 *   205.2  the year's tax on the items, less the current payment made
 *   205.5  the year's tax is not at least 50% (the rate `205.4`, read on 31 December) below last
 *          year's, and the current payment was not paid in full: interest is due under the Code
 *          (272) from 15 June to the declaration's day — said in the notes, not computed, since 272.2
 *          charges it on the company's arrears net of its overpayments across taxes
 *   205.8  a company that existed for part of the year: each item in proportion (OwnProperty's months)
 *
 * An item the law cannot assess (an Unresolved) leaves the whole year unresolved, naming it.
 * Individuals do not declare this way: the tax authority computes their tax from their declaration
 * (205.11), paid by 15 November (205.14) — assess each item with `OwnProperty`.
 */
#[Article('205.2', 'Property tax declaration')]
final class CloseYear implements Stage
{
    public function __construct(private readonly RateTable $rates) {}

    public function handle(Holding $h, Closure $next): Outcome
    {
        $event = $h->event;

        if (!$event instanceof ClosePropertyYear) {
            return $next($h);
        }

        $company = $event->company;

        if ($company->kind === PartyKind::State) {
            return $h->notTaxable(new Citation('205.2'), 'The state does not pay property tax on its own property.');
        }

        if ($company->isIndividual()) {
            return $h->notTaxable(new Citation('205.2'), 'Only a company or organization declares its property year by 1 April; the tax authority computes an individual\'s tax from the declaration (205.11), paid by 15 November (205.14). Assess each item with OwnProperty.');
        }

        $tax = Money::GEL(0);
        $notes = [];

        foreach ($event->items as $i => $item) {
            $outcome = $next($h->for($event->holding($item)));
            $label = 'Item ' . ($i + 1) . ' (' . self::describe($item) . ')';

            if ($outcome instanceof Unresolved) {
                return $h->unresolved($outcome->basis(), "$label: {$outcome->reason}");
            }

            if (property_exists($outcome, 'amount') && $outcome->amount instanceof Money) {
                $tax = $tax->plus($outcome->amount);
                $notes[] = "$label: {$outcome->amount} ({$outcome->basis()->ref}).";
            } else {
                $notes[] = "$label: none ({$outcome->basis()->ref}).";
            }
        }

        $paid = $event->paid();
        $balance = $tax->minus($paid);
        $due = Deadline::of(Collection::AnnualDeclaration, $event->date());

        $notes[] = "The year's tax on property: $tax (205.2).";

        if ($event->months < 12) {
            $notes[] = "The company existed {$event->months} of 12 months: each item in proportion (205.8).";
        }

        if ($paid->isPositive()) {
            $notes[] = "Current payment of $paid credited (205.3): " . ($balance->isNegative() ? "{$balance->negated()} overpaid." : "$balance left to pay by {$due->format('Y-m-d')}.");
        }

        $this->interestNote($event, $tax, $notes);

        return new Levied(
            Holding::TAX, new Citation('205.2', 'Property tax declaration'), $company, 1, 'declaration balance', $balance, $balance,
            Collection::AnnualDeclaration, $due, $notes,
        );
    }

    /**
     * 205.5 — the year's actual tax does not bear out a reduction of at least 50%, and the current
     * payment was not paid in full.
     *
     * @param list<string> $notes
     */
    private function interestNote(ClosePropertyYear $event, Money $tax, array &$notes): void
    {
        $last = $event->lastYearTax;
        $full = $event->fullCurrentPayment();

        if ($last === null || $full === null || !$event->paid()->lessThan($full)) {
            return;
        }

        try {
            $share = $this->rates->rate('205.4', $event->date())->percent;
        } catch (OutOfBoundsException) {
            $notes[] = "No rate 205.4 is in force on {$event->date()->format('Y-m-d')}, so whether 205.5's interest is due is not decided.";

            return;
        }

        if ($last->isPositive() && !$last->minus($tax)->lessThan($last->percent($share))) {
            return;
        }

        $notes[] = "The current payment of {$event->paid()} was less than $full, and the year's tax of $tax is not at least $share% below last year's $last: "
            . "interest is due under 272 from {$event->year}-06-15 to the declaration's day (205.5), not computed here.";
    }

    private static function describe(PropertyItem $item): string
    {
        return $item->kind->name . ($item->value === null ? '' : ", {$item->value}");
    }
}
