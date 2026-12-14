<?php

declare(strict_types=1);

namespace GeorgianTax\ProfitTax\Stage;

use Closure;
use GeorgianTax\Domain\Event\PayProfitInstalment;
use GeorgianTax\Domain\Party\PartyKind;
use GeorgianTax\Domain\Party\Status;
use GeorgianTax\ProfitTax\Outflow;
use Mchekhashvili\Money\Money;
use Mchekhashvili\TaxLegislation\Engine\Outcome\Collection;
use Mchekhashvili\TaxLegislation\Engine\Outcome\Levied;
use Mchekhashvili\TaxLegislation\Engine\Outcome\Outcome;
use Mchekhashvili\TaxLegislation\Law\Article;
use Mchekhashvili\TaxLegislation\Law\Citation;
use OutOfBoundsException;

/**
 * A company's current payment of profit tax (155.1): a quarter (the rate `155.1`, read on the due
 * day) of the past year's annual tax, by the 15th of May, July, September and December, as a `Levied`
 * of one current payment. It is paid on account of the year's tax and credited against it (155.6).
 *
 * Only a company whose profit tax object is the calendar year makes one (155.1: "in the part of its
 * activity whose object is set by the calendar year"): a bank or lender (97.12) and a non-resident
 * company without a Georgian PE, for its property sales or rent from non-agents (97.5, 97.11). Any
 * other company is taxed on what it pays out, month by month (97.1, 153.1.ბ) — no current payment.
 *
 *   155.2  no annual tax in the past year (no taxable profit): no current payment
 *   155.3  the expected taxable profit at least 50% (the rate `155.3`, read on the due day) below the
 *          past year's, and the tax authority told before the payment fell due: the amount the company
 *          chose, or nothing
 *   155.5  given the past year's profit taxed at this year's rate: a quarter of that
 *   155.1  otherwise: a quarter of the past year's tax
 *
 * The tax authority must be told before the payment's term arrives (155.3: "ვადის დადგომამდე"),
 * read as a day before the due day; one notice serves every later payment of the year.
 *
 * Not modelled: 155.4's late-payment interest when the year's actual profit does not bear out the
 * 50% fall (from each payment's due day to the declaration's), under the Code's interest rules, and
 * 155.7's enforcement. An individual entrepreneur's current payments of income tax (155.1) are not
 * modelled either: the engine does not keep an entrepreneur's annual year.
 */
#[Article('155.1', 'Current payments of profit tax')]
final class CurrentPayment implements Stage
{
    public function handle(Outflow $o, Closure $next): Outcome
    {
        $event = $o->event;

        if (!$event instanceof PayProfitInstalment) {
            return $next($o);
        }

        $company = $event->company;
        $cite = new Citation('155.1', 'Current payment of profit tax');

        if (!in_array($company->kind, [PartyKind::Company, PartyKind::Organization], true)) {
            return $o->notTaxable(new Citation('96'), 'Only a company or organization pays profit tax; an individual entrepreneur\'s current payments are income tax\'s.');
        }

        $yearly = $company->is(Status::CreditInstitution) && ($company->isResident() || $company->hasGeorgianPE)
            ? '97.12'
            : ($company->kind === PartyKind::Company && $company->isNonResidentWithoutPE() ? '97.5, 97.11' : null);

        if ($yearly === null) {
            return $o->notTaxable($cite, 'Only a company taxed on the calendar year makes current payments: a bank or lender (97.12), or a non-resident company on its property sales or rent from non-agents (97.5, 97.11). This one is taxed on what it pays out, month by month (97.1).');
        }

        $due = $event->dueOn();

        try {
            $share = $o->rates->rate('155.1', $due)->percent;
        } catch (OutOfBoundsException) {
            return $o->unresolved($cite, "No rate 155.1 is in force on {$due->format('Y-m-d')}.");
        }

        $last = $event->lastYearTax;
        $ordinal = ['first', 'second', 'third', 'fourth'][$event->instalment - 1];
        $notes = ["The $ordinal of {$event->year}'s four current payments, due by {$due->format('Y-m-d')} (155.1). Its object is the year ($yearly)."];

        if ($last->isZero()) {
            return $o->notTaxable(new Citation('155.2'), implode(' ', [...$notes, "No profit tax for " . ($event->year - 1) . ", so no current payments for {$event->year}."]));
        }

        $base = $last;
        $basis = $cite;
        $notes[] = ($event->year - 1) . "'s annual profit tax: $last.";

        if ($event->atCurrentRate !== null) {
            $base = $event->atCurrentRate;
            $basis = new Citation('155.5', 'Current payment at the year\'s rate');
            $notes[] = "Worked out at {$event->year}'s rate: $base (155.5).";
        }

        $payment = $base->percent($share);

        if ($event->expectedProfit !== null) {
            $reduction = $this->reduction($o, $event, $payment, $notes);

            if ($reduction !== null) {
                return $reduction->isZero()
                    ? $o->notTaxable(new Citation('155.3'), implode(' ', [...$notes, 'Nothing paid.']))
                    : $this->levied($event, new Citation('155.3', 'Reduced current payment'), $reduction, $notes);
            }
        }

        $notes[] = "$share% of $base: $payment.";

        return $this->levied($event, $basis, $payment, $notes);
    }

    /**
     * 155.3 — the amount to pay when the reduction is allowed, or null (with the reason in the notes)
     * when it is not.
     *
     * @param list<string> $notes
     */
    private function reduction(Outflow $o, PayProfitInstalment $event, Money $payment, array &$notes): ?Money
    {
        $last = $event->lastYearProfit;
        $expected = $event->expectedProfit;
        $due = $event->dueOn();

        try {
            $fallShare = $o->rates->rate('155.3', $due)->percent;
        } catch (OutOfBoundsException) {
            $notes[] = "No rate 155.3 is in force on {$due->format('Y-m-d')}, so the payment is not reduced.";

            return null;
        }

        if (!$last->isPositive() || $last->minus($expected)->lessThan($last->percent($fallShare))) {
            $notes[] = "The expected taxable profit of $expected is not at least $fallShare% below last year's $last: not reduced (155.3).";

            return null;
        }

        if ($event->notifiedOn === null || $event->notifiedOn >= $due) {
            $when = $event->notifiedOn === null ? 'was not told' : "was told on {$event->notifiedOn->format('Y-m-d')}";
            $notes[] = "The expected taxable profit of $expected is $fallShare% or more below last year's $last, but the tax authority $when, not before the payment fell due: not reduced (155.3).";

            return null;
        }

        $pay = $event->reducedTo ?? Money::zero($payment->currency);

        if ($pay->greaterThan($payment)) {
            $notes[] = "The amount chosen, $pay, is more than the payment itself: not a reduction (155.3).";

            return null;
        }

        $notes[] = "Expected taxable profit $expected, at least $fallShare% below last year's $last, told on {$event->notifiedOn->format('Y-m-d')}: the payment of $payment is reduced to $pay (155.3). If the year does not bear the fall out and the payments were not made in full, interest runs from the due day to the declaration's (155.4).";

        return $pay;
    }

    /** @param list<string> $notes */
    private function levied(PayProfitInstalment $event, Citation $citation, Money $amount, array $notes): Levied
    {
        return new Levied(
            Outflow::TAX, $citation, $event->company, 1, 'current payment', $amount, $amount,
            Collection::AnnualDeclaration, $event->dueOn(),
            [...$notes, "Paid on account of {$event->year}'s tax and credited against it (155.6), declared by 1 April " . ($event->year + 1) . ' (153.1).'],
        );
    }
}
