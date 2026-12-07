<?php

declare(strict_types=1);

namespace GeorgianTax\ProfitTax\Stage;

use Closure;
use GeorgianTax\Domain\Event\Expense;
use GeorgianTax\Domain\Event\ExpenseNature;
use GeorgianTax\Domain\Event\GamblingActivity;
use GeorgianTax\Domain\Event\Gift;
use GeorgianTax\Domain\Event\NonMarketDeal;
use GeorgianTax\Domain\Event\Pay;
use GeorgianTax\Domain\Event\SelfSupply;
use GeorgianTax\Domain\Event\SelfSupplyReason;
use GeorgianTax\Domain\Event\Sell;
use GeorgianTax\Domain\Income\IncomeKind;
use GeorgianTax\Domain\Party\Party;
use GeorgianTax\Domain\Party\PartyKind;
use GeorgianTax\Domain\Party\Status;
use Mchekhashvili\TaxLegislation\Engine\Outcome\Outcome;
use Mchekhashvili\TaxLegislation\Law\Article;
use Mchekhashvili\TaxLegislation\Law\Citation;
use GeorgianTax\ProfitTax\Outflow;
use GeorgianTax\ProfitTax\OutflowKind;

/**
 * Who pays profit tax (Art. 96) and on what (Art. 97). A resident company or a Georgian PE pays on
 * value leaving it; ordinary income and ordinary business costs create no profit tax at all.
 *
 * 97.1 sets the gambling activities of 97.9–9³ aside: in that part the object is the month's stakes
 * (less winnings), taxed by `CloseGamblingMonth`, so a cost, gift or dividend the caller places in
 * that part (`gamblingPart`) is not one of 97.1's objects — nor is a deal off the market price (98¹.4)
 * or a shortage (98³.2) there. Which dividend comes from that profit is
 * the caller's to count — 97.9² deems it paid first. 97.2 (an organization) and 97.3 (a Georgian PE)
 * have no such exception in their own words, so there the outflow is Unresolved.
 */
#[Article('96–97', 'Profit taxpayer and object')]
final class IdentifyOutflow implements Stage
{
    public function handle(Outflow $o, Closure $next): Outcome
    {
        $event = $o->event;
        $company = $event instanceof Gift ? $event->donor : $event->payer() ?? $event->recipient();

        if (!$this->isProfitTaxpayer($company)) {
            return $this->receiverNote($o) ?? $o->notTaxable($this, 'No resident company or Georgian PE is paying anything out.');
        }

        if ($company->is(Status::CreditInstitution)) {
            return $o->notTaxable(new Citation('97.12'), 'Banks and lenders pay profit tax on the year (a CloseYear event) at 20% (98.4), not on distributions.');
        }

        if (($part = $this->gamblingPart($event)) !== null) {
            return $this->inGamblingPart($o, $company, $part);
        }

        return match (true) {
            $event instanceof Pay && $event->for === IncomeKind::Dividend
                => $next($o->as($company, OutflowKind::Distribution, $event->amount)),
            $event instanceof NonMarketDeal => $event->shortfall()->isPositive()
                ? $next($o->as($company, OutflowKind::DeemedDistribution, $event->shortfall()))
                : $o->notTaxable(new Citation('98¹.4'), 'The deal was at or above market for the company; nothing was distributed.'),
            $event instanceof Expense => $next($o->as(
                $company,
                $event->nature === ExpenseNature::Representation ? OutflowKind::Representation : OutflowKind::NonBusinessExpense,
                $event->amount,
            )),
            $event instanceof Gift => $next($o->as($company, OutflowKind::FreeSupply, $event->value)),
            $event instanceof SelfSupply && $event->reason === SelfSupplyReason::Shortage
                => $next($o->as($company, OutflowKind::FreeSupply, $event->value)),
            default => $this->receiverNote($o)
                ?? $o->notTaxable(new Citation('97.1'), 'An ordinary business payment; profit tax arises only when profit leaves the company.'),
        };
    }

    /** The gambling activity whose part a dividend, a cost, a gift, a non-market deal or a shortage belongs to, if the caller says so. */
    private function gamblingPart(object $event): ?GamblingActivity
    {
        return match (true) {
            $event instanceof Pay && $event->for === IncomeKind::Dividend, $event instanceof Expense, $event instanceof Gift
                => $event->gamblingPart,
            $event instanceof NonMarketDeal && $event->shortfall()->isPositive() => $event->gamblingPart,
            $event instanceof SelfSupply && $event->reason === SelfSupplyReason::Shortage => $event->gamblingPart,
            default => null,
        };
    }

    /** Art. 97.1 — its objects are not those of the gambling part (97.9–9³); 97.9² — dividends come from that profit first. */
    private function inGamblingPart(Outflow $o, Party $company, GamblingActivity $part): Outcome
    {
        $object = $part->objectArticles();
        $activity = $part->describe();
        $base = $part === GamblingActivity::OnlineTotalizator
            ? "the month's stakes (less winnings, for players who are foreign citizens)"
            : "the month's stakes less winnings";

        if ($company->kind === PartyKind::Organization || !$company->isResident()) {
            $whose = $company->kind === PartyKind::Organization ? "an organization's objects (97.2)" : "a Georgian PE's (97.3)";

            return $o->unresolved(new Citation('97.1'), "97.1 sets the gambling part ($object) aside for a resident company; the Code does not say so for $whose, so whether this outflow from $activity is taxed is not settled.");
        }

        $event = $o->event;

        if ($event instanceof Pay) {
            return $o->notTaxable(new Citation('97.9²'), "A dividend paid out of the profit of $activity, which is deemed distributed first (97.9²): that profit is taxed on the month ($object), and 97.1 sets that part aside, so its distribution is not a profit tax object.");
        }

        $what = match (true) {
            $event instanceof Gift => 'A free supply',
            $event instanceof NonMarketDeal => 'A deal off the market price (98¹.4, a deemed distribution)',
            $event instanceof SelfSupply => 'A shortage (98³.2, a free supply)',
            $event->nature === ExpenseNature::Representation => 'A representation cost',
            default => 'A cost',
        };

        return $o->notTaxable(new Citation('97.1'), "$what in the part of $activity: there the object is $base ($object, a CloseGamblingMonth event), and 97.1 sets that part aside, so it is not one of 97.1's objects.");
    }

    /** Art. 96 — a resident company or organization, or a non-resident's Georgian PE. */
    private function isProfitTaxpayer(?Party $party): bool
    {
        if ($party === null || !in_array($party->kind, [PartyKind::Company, PartyKind::Organization], true)) {
            return false;
        }

        return $party->isResident() || $party->hasGeorgianPE;
    }

    /**
     * A company *receiving* income pays nothing until it distributes (97.1); a foreign one is withheld
     * under 134 (97.4) — but for a non-resident company's income from selling property (97.5–6) and
     * rent paid by someone who is not a tax agent (97.11), which it declares on the year.
     */
    private function receiverNote(Outflow $o): ?Outcome
    {
        $event = $o->event;
        $recipient = $event->recipient();

        if (!in_array($recipient->kind, [PartyKind::Company, PartyKind::Organization], true) || $event->income()->isZero()) {
            return null;
        }

        if (!$recipient->isNonResidentWithoutPE()) {
            return $o->notTaxable(new Citation('97.1'), 'Income received is not taxed; profit tax arises when it is distributed.');
        }

        if ($recipient->kind === PartyKind::Company && $event instanceof Sell && $event->broker === null) {
            return $o->notTaxable(new Citation('97.5'), 'Income a non-resident company gets from selling property (97.6) is not withheld (97.4): the company declares the year\'s Georgian-source income from such sales less deductions, at 15% (a CloseNonResidentYear event of NonResidentIncome::PropertySales).');
        }

        if ($recipient->kind === PartyKind::Company && in_array($event->kind(), [IncomeKind::Rent, IncomeKind::ResidentialRent], true)
            && !($event->payer()?->kind->canWithhold() ?? false)) {
            return $o->notTaxable(new Citation('97.11'), 'Rent paid to a non-resident company by someone who is not a tax agent (154.1) is not withheld (97.4): the company declares the year\'s Georgian-source income less deductions, at 15% (a CloseNonResidentYear event of NonResidentIncome::Rent).');
        }

        return $o->notTaxable(new Citation('97.4'), "A non-resident's Georgian-source income is withheld at source under Art. 134 — see the income outcome.");
    }
}
