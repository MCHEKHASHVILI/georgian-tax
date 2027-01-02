<?php

declare(strict_types=1);

namespace GeorgianTax\IncomeTax\Stage;

use Closure;
use GeorgianTax\Domain\Event\CloseGamblingMonth;
use GeorgianTax\Domain\Event\GamblingActivity;
use GeorgianTax\Engine\Deadline;
use GeorgianTax\IncomeTax\Assessment;
use Mchekhashvili\TaxLegislation\Engine\Outcome\Collection;
use Mchekhashvili\TaxLegislation\Engine\Outcome\Outcome;
use Mchekhashvili\TaxLegislation\Engine\Outcome\Taxable;
use Mchekhashvili\TaxLegislation\Law\Article;
use Mchekhashvili\TaxLegislation\Law\Citation;
use OutOfBoundsException;

/**
 * An individual organizing gambling pays income tax on the month of that activity, in its part
 * (80.7, 80.7¹, 309.16) — the counterpart of profit tax's 97.9–9³ for a company:
 *
 *   - a gaming hall or online gambling on stakes less winnings paid, at 20% (80.7, 81.3¹);
 *   - online gambling's part from foreign citizens on the same object, at 5% (80.7, 81.3³ — 81.3¹
 *     leaves that part out);
 *   - an online totalizator on the month's stakes, at 7% (309.16, which names income tax too);
 *   - its part from foreign citizens on stakes less winnings paid to them, at 5% (80.7¹, 81.3³).
 *
 * The rates have a history (rates.php): 81.3¹ from 1 January 2024 (15%, Law №3902-XIIIმს-Xმპ; 15%
 * again as Law №2590-XIმს-Xმპ restated it from 1 June 2024; 20% from 1 January 2025), 309.16's 7% of
 * the stakes from 1 January 2017 (Law №97-Iს; restated by №2590 from 1 June 2024), 81.3³ from
 * 1 December 2024, when the part from foreign citizens began. A month before a rate's first day is
 * Unresolved: an individual's gaming hall or online gambling before 2024 too (80.7 and 81.3¹ as
 * they read then are not recorded here; Law №1191-VIIრს-Xმპ amended 80 and 81 from 2022).
 *
 * The reporting period is the calendar month (135.3–4), declared by the 15th of the next (153.11 for
 * 80.7 and 80.7¹, whose objects stay out of the annual declaration, 153.1.ა; 309.16 for the
 * totalizator's stakes, paid then too). A month whose winnings exceed its stakes has no object, and the Code gives no carry-forward.
 *
 * 82.1.ძ exempts a totalizator organizer's income from that activity; 309.16 and 80.7¹ tax the online
 * totalizator's month in their own words, which 82.1.ძ would leave without effect for an individual,
 * so they are read as the special rule, and the outcome's notes say so.
 *
 * It comes before every other stage: the event carries no income of its own (the figures are the
 * month's), so IdentifyTaxpayer would otherwise find nothing, and the exemptions, special regimes and
 * 82.2's allowance are for income received, not for this object. A company, organization or PE pays
 * profit tax on it (97.9–9³; see ProfitTax's AssessGamblingMonth).
 */
#[Article('80.7, 80.7¹, 309.16', 'Income tax object of gambling organizers')]
final class AssessGamblingMonth implements Stage
{
    public function handle(Assessment $a, Closure $next): Outcome
    {
        $event = $a->event;

        if (!$event instanceof CloseGamblingMonth) {
            return $next($a);
        }

        $organizer = $event->organizer;

        if (!$organizer->isIndividual()) {
            return $a->notTaxable(new Citation('96'), "An organizer that is not an individual pays profit tax on the month (97.9–9³), not income tax.");
        }

        [$object, $rateArticle, $rateName] = $this->law($event);
        $monthEnd = $event->date();
        $period = $monthEnd->format('Y-m');
        $cite = new Citation($rateArticle, $rateName);

        try {
            $rate = $a->rates->rate($rateArticle, $monthEnd);
        } catch (OutOfBoundsException) {
            return $a->unresolved($cite, "No rate $rateArticle is in force on {$monthEnd->format('Y-m-d')}.");
        }

        $players = $event->foreignPlayers ? ' from players who are foreign citizens' : '';

        if ($object === '309.16') {
            $base = $event->stakes;
            $notes = ["Stakes received in $period: $base, taxed whole; winnings are not deducted (309.16)."];
        } else {
            $base = $event->stakes->minus($event->paidOut());
            $notes = ["Stakes received$players in $period {$event->stakes} less winnings paid {$event->paidOut()} = $base ($object)."];
        }

        if ($event->activity === GamblingActivity::OnlineTotalizator) {
            $notes[] = "82.1.ძ exempts a totalizator organizer's income from that activity; $object taxes the online totalizator's month in its own words and is read as the special rule.";
        }

        if (!$base->isPositive()) {
            return $a->notTaxable(new Citation($object), implode(' ', [...$notes, "Nothing to tax for $period."]));
        }

        $due = Deadline::of(Collection::MonthlyDeclaration, $monthEnd);
        $notes[] = $object === '309.16'
            ? 'Declared and paid by the 15th of the next month (309.16).'
            : 'Declared monthly, by the 15th of the next month (153.11), not in the annual declaration (153.1.ა).';

        return new Taxable(
            Assessment::TAX, $cite, $organizer, $base, $rate, $base->percent($rate->percent),
            Collection::MonthlyDeclaration, null, $due, $notes, countsAsTurnover: false,
        );
    }

    /** @return array{string, string, string} the object's article, the rate's article and its name */
    private function law(CloseGamblingMonth $event): array
    {
        return match (true) {
            $event->activity === GamblingActivity::OnlineTotalizator && !$event->foreignPlayers
                => ['309.16', '309.16', 'Online totalizator: stakes'],
            $event->activity === GamblingActivity::OnlineTotalizator
                => ['80.7¹', '81.3³', 'Online gambling and totalizators: foreign players'],
            $event->foreignPlayers
                => ['80.7', '81.3³', 'Online gambling and totalizators: foreign players'],
            default
                => ['80.7', '81.3¹', 'Gaming halls and online gambling'],
        };
    }
}
