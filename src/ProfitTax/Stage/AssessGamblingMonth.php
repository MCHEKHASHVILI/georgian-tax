<?php

declare(strict_types=1);

namespace GeorgianTax\ProfitTax\Stage;

use Closure;
use DateTimeImmutable;
use GeorgianTax\Domain\Event\CloseGamblingMonth;
use GeorgianTax\Domain\Event\GamblingActivity;
use GeorgianTax\Domain\Party\PartyKind;
use GeorgianTax\Engine\Deadline;
use GeorgianTax\ProfitTax\Outflow;
use Mchekhashvili\TaxLegislation\Engine\Outcome\Collection;
use Mchekhashvili\TaxLegislation\Engine\Outcome\Outcome;
use Mchekhashvili\TaxLegislation\Engine\Outcome\Taxable;
use Mchekhashvili\TaxLegislation\Law\Article;
use Mchekhashvili\TaxLegislation\Law\Citation;
use Mchekhashvili\TaxLegislation\Rate;
use OutOfBoundsException;

/**
 * A gambling organizer pays profit tax on the month of its gambling activity, not on what it pays
 * out (97.1 sets 97.9–9³ aside):
 *
 *   - an online totalizator on the month's stakes, at 7% (97.9, 309.16);
 *   - its part from foreign citizens on stakes less winnings paid to them, at 5% (97.9³, 98.5);
 *   - a gaming hall or online gambling on stakes less winnings paid, at 20% (97.9¹, 98.6);
 *   - online gambling's part from foreign citizens on the same object, at 5% (97.9¹, 98.5).
 *
 * The rates have a history (rates.php): 309.16 as it reads from 1 June 2024, 98.5 from 1 December
 * 2024, when the part from foreign citizens began, 98.6 from 1 January 2025. A month before a rate's
 * first day is Unresolved, but for 97.9¹'s object before 98.6: Law №3902-XIIIმს-Xმპ of 13.12.2023
 * (in force from 1 January 2024, its Art. 2) gave 97.9¹ its gaming halls and online gambling on stakes
 * less winnings, restated 98.1 at 15% "except as provided for by paragraphs 2 and 4" and deleted 98.3
 * (online games of chance at 10%), so in 2024 that object is taxed at 98.1 (the consolidated
 * publications 218, 222 and 223 read so; no law touched 97 or 98 between №3902 and №4364, whose 98.1
 * from 1 December 2024 adds only 98.5 to its exceptions).
 *
 * Before 2024, 97.9¹ read as Law №1191-VIIრს-Xმპ of 22.12.2021 gave it from 1 January 2022 (its Art. 2;
 * consolidated publications 182 and 201 read so): only games of chance in systemic-electronic form
 * had the monthly object, stakes less winnings paid, taxed at 10% (98.3, which №3902 deleted). So:
 *
 *   - online gambling in 2022–2023: 97.9¹ at 98.3's 10%;
 *   - online gambling in 2017–2021: no monthly object — 97 had no 97.9¹ then (publication 175), and
 *     99.1.ს's exemption left out games in systemic-electronic form, so its profit was taxed when
 *     distributed (97.1; 309.133 says so of a dividend out of that profit of before 2022): NotTaxable;
 *   - a gaming hall in 2017–2023: no monthly object either — 97.9¹ did not name it until №3902, and
 *     99.1.ს exempted the distribution of a gaming machine hall's profit (publications 133, 175, 201):
 *     NotTaxable, the exemption the caller's to claim on the distribution (ExemptProfit);
 *   - an online totalizator from 2017: 309.16 at 7% of the stakes (rates.php; Law №97-Iს);
 *   - before 2017, 98.1's first day in rates.php: Unresolved — the Code's earlier profit tax is not recorded.
 *
 * None of these is grossed up — 97.10 grosses up the objects of 97.1–3 only. The reporting period is
 * the calendar month (135.3–4), declared and paid by the 15th of the next (153.10, 309.16).
 *
 * A month whose winnings paid exceed its stakes has no object; the Code gives no carry-forward of
 * that excess (121's losses are of gross income less deductions), so none is noted.
 *
 * The payers: 153.10 names resident companies, organizations and Georgian PEs for 97.9¹ and 9³; an
 * individual organizer pays income tax instead (80.7, 80.7¹, 309.16; IncomeTax's AssessGamblingMonth). How a
 * non-resident company without a Georgian PE would declare it the Code does not say: Unresolved.
 *
 * 97.1's own objects in the gambling part — a cost, a gift, a dividend out of this profit (deemed
 * paid first, 97.9²) — are not taxed when the caller places them there (`gamblingPart` on the Expense,
 * Gift or dividend Pay; see IdentifyOutflow). Counting which dividend that profit funds is the caller's.
 */
#[Article('97.9–9³', 'Profit tax object of gambling organizers')]
final class AssessGamblingMonth implements Stage
{
    /** Law №3902-XIIIმს-Xმპ, Art. 2: 97.9¹'s object and 98.1 as read here, from 1 January 2024. */
    private const string FROM = '2024-01-01';

    /** rates.php's first day for 98.1, profit tax on distribution; before it nothing is recorded here. */
    private const string RECORDED_FROM = '2017-01-01';

    /** Law №1191-VIIრს-Xმპ, Art. 2: 97.9¹, games of chance in systemic-electronic form, from 1 January 2022. */
    private const string ONLINE_FROM = '2022-01-01';

    public function handle(Outflow $o, Closure $next): Outcome
    {
        $event = $o->event;

        if (!$event instanceof CloseGamblingMonth) {
            return $next($o);
        }

        $organizer = $event->organizer;
        [$object, $rateArticle, $rateName] = $this->law($event);
        $objectCite = new Citation($object);

        if (!in_array($organizer->kind, [PartyKind::Company, PartyKind::Organization], true)) {
            return $o->notTaxable(new Citation('96'), "An individual organizer pays income tax on it (80.7, 80.7¹, 309.16), not profit tax.");
        }

        if (!$organizer->isResident() && !$organizer->hasGeorgianPE) {
            return $o->unresolved($objectCite, 'The monthly declaration (153.10) names resident companies, organizations and Georgian PEs; the Code does not say how a non-resident without a Georgian PE declares this object.');
        }

        $monthEnd = $event->date();
        $period = $monthEnd->format('Y-m');
        $cite = new Citation($rateArticle, $rateName);

        $rateNotes = [];

        try {
            $rate = $o->rates->rate($rateArticle, $monthEnd);
        } catch (OutOfBoundsException) {
            $law = match (true) {
                $rateArticle !== '98.6' => $o->unresolved($cite, "No rate $rateArticle is in force on {$monthEnd->format('Y-m-d')}."),
                $monthEnd->format('Y-m-01') < self::FROM => $this->beforeLaw3902($o, $event, $monthEnd),
                default => $this->at98_1($o, $monthEnd, $cite),
            };

            if ($law instanceof Outcome) {
                return $law;
            }

            [$rate, $cite, $rateNotes] = $law;
        }

        $players = $event->foreignPlayers ? ' from players who are foreign citizens' : '';

        if ($event->activity === GamblingActivity::OnlineTotalizator && !$event->foreignPlayers) {
            $base = $event->stakes;
            $notes = ["Stakes received in $period: $base, taxed whole; winnings are not deducted (309.16)."];
        } else {
            $base = $event->stakes->minus($event->paidOut());
            $notes = ["Stakes received$players in $period {$event->stakes} less winnings paid {$event->paidOut()} = $base ($object)."];
        }

        if (!$base->isPositive()) {
            return $o->notTaxable($objectCite, implode(' ', [...$notes, "Nothing to tax for $period."]));
        }

        $due = Deadline::of(Collection::MonthlyDeclaration, $monthEnd);

        return new Taxable(
            Outflow::TAX, $cite, $organizer, $base, $rate, $base->percent($rate->percent),
            Collection::MonthlyDeclaration, null, $due, [...$notes, ...$rateNotes], countsAsTurnover: false,
        );
    }

    /**
     * 2024, before 98.6: 97.9¹'s object at 98.1 (Law №3902-XIIIმს-Xმპ).
     *
     * @return Outcome|array{Rate, Citation, list<string>}
     */
    private function at98_1(Outflow $o, DateTimeImmutable $monthEnd, Citation $cite): Outcome|array
    {
        try {
            $rate = $o->rates->rate('98.1', $monthEnd);
        } catch (OutOfBoundsException) {
            return $o->unresolved($cite, "Neither 98.6 nor 98.1 is in force on {$monthEnd->format('Y-m-d')}.");
        }

        return [$rate, new Citation('98.1', 'Profit tax rate'), ["98.6 is not in force on {$monthEnd->format('Y-m-d')}: 97.9¹'s object is taxed at 98.1, whose exceptions (98.2, 98.4; 98.5 from 1 December 2024) do not reach it."]];
    }

    /**
     * A gaming hall's or online gambling's month before 1 January 2024, when Law №3902-XIIIმს-Xმპ gave
     * 97.9¹ its present object: online gambling at 98.3 from 1 January 2022 (Law №1191-VIIრს-Xმპ), no
     * monthly object before then or for a gaming hall, nothing known before 98.1's first day.
     *
     * @return Outcome|array{Rate, Citation, list<string>}
     */
    private function beforeLaw3902(Outflow $o, CloseGamblingMonth $event, DateTimeImmutable $monthEnd): Outcome|array
    {
        $day = $monthEnd->format('Y-m-d');

        if ($monthEnd->format('Y-m-d') < self::RECORDED_FROM) {
            return $o->unresolved(new Citation('97.9¹'), "$day is before 1 January 2017, where the profit tax on distribution recorded here (98.1) begins: the Code's profit tax before then is not recorded.");
        }

        if ($event->activity === GamblingActivity::OnlineGambling && $monthEnd->format('Y-m-01') >= self::ONLINE_FROM) {
            try {
                $rate = $o->rates->rate('98.3', $monthEnd);
            } catch (OutOfBoundsException) {
                return $o->unresolved(new Citation('98.3'), "No rate 98.3 is in force on $day.");
            }

            return [$rate, new Citation('98.3', 'Games of chance in systemic-electronic form'), [
                "Before 1 January 2024 (Law №3902-XIIIმს-Xმპ) 97.9¹ was the object of games of chance in systemic-electronic form alone, as Law №1191-VIIრს-Xმპ added it from 1 January 2022, taxed at 98.3's 10%.",
            ]];
        }

        $why = $event->activity === GamblingActivity::GamingHall
            ? "Before 1 January 2024 (Law №3902-XIIIმს-Xმპ) 97.9¹ gave no gaming hall a monthly object: it named games of chance in systemic-electronic form alone (from 1 January 2022, Law №1191-VIIრს-Xმპ). A gaming hall's profit stayed under 97.1, and 99.1.ს as it then read exempted its distribution — an exemption to claim on the distribution."
            : "Before 1 January 2022 (Law №1191-VIIრს-Xმპ, which added 97.9¹) online gambling had no monthly object: its profit was taxed when distributed (97.1), 99.1.ს's exemption leaving out games in systemic-electronic form (309.133 says so of a dividend out of that profit).";

        return $o->notTaxable(new Citation('97.1'), "$why Nothing is taxed on the month.");
    }

    /** @return array{string, string, string} the object's article, the rate's article and its name */
    private function law(CloseGamblingMonth $event): array
    {
        return match (true) {
            $event->activity === GamblingActivity::OnlineTotalizator && !$event->foreignPlayers
                => ['97.9', '309.16', 'Online totalizator: stakes'],
            $event->activity === GamblingActivity::OnlineTotalizator
                => ['97.9³', '98.5', 'Online gambling and totalizators: foreign players'],
            $event->foreignPlayers
                => ['97.9¹', '98.5', 'Online gambling and totalizators: foreign players'],
            default
                => ['97.9¹', '98.6', 'Gaming halls and online gambling'],
        };
    }
}
