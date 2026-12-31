<?php

declare(strict_types=1);

namespace GeorgianTax\IncomeTax\Rule\Withholding;

use GeorgianTax\Domain\Income\IncomeKind;
use Mchekhashvili\TaxLegislation\Engine\Outcome\Outcome;
use GeorgianTax\IncomeTax\Assessment;
use GeorgianTax\IncomeTax\Rule\Rule;
use Mchekhashvili\TaxLegislation\Law\Article;
use Mchekhashvili\TaxLegislation\Law\Citation;

/**
 *   154.1.ე   promo draws, casinos and gambling clubs (in the part of organizing a gambling tournament or,
 *             for a casino, an international gambling tournament), lotto, bingo and lotteries withhold
 *             the tax on the win they pay a person: 20% (81.1), and an international gambling tournament's
 *             win at 81.3⁴'s 20% (Law №1904/5-VIმს-XIმპ);
 *   154.1.ე¹  gaming halls and online gambling withhold 5% of each withdrawal (80.8, 81.3²).
 */
#[Article('154.1.ე, ე¹', 'Winnings')]
final class Winnings implements Rule
{
    /** The day 8.57, 81.3⁴ and 82.1.ძ² take effect: Law №1904/5-VIმს-XIმპ's publication, the law being in force on it (see docs/law/README.md). */
    public const string INTERNATIONAL_TOURNAMENTS_FROM = '2026-10-30';

    public function assess(Assessment $a): ?Outcome
    {
        return match (true) {
            $a->is(IncomeKind::LotteryWin, IncomeKind::PromoDrawWin, IncomeKind::TournamentWin) => $a->withheld(new Citation('154.1.ე'), '81.1'),
            $a->is(IncomeKind::InternationalTournamentWin) => $this->internationalTournament($a),
            $a->is(IncomeKind::GamingAccountWithdrawal) => $a->withheld(new Citation('154.1.ე¹'), '81.3²'),
            default => null,
        };
    }

    private function internationalTournament(Assessment $a): Outcome
    {
        if ($a->before(self::INTERNATIONAL_TOURNAMENTS_FROM)) {
            return $a->withheld(new Citation('154.1.ე'), '81.1', [
                'Before Law №1904/5-VIმს-XIმპ the Code had no international gambling tournament (8.57) or its rate (81.3⁴): a casino tournament\'s win, at the general rate.',
            ]);
        }

        return $a->withheld(new Citation('154.1.ე'), '81.3⁴', [
            'An international gambling tournament as the Law on Organizing Lotteries, Gambling and Other Prize Games defines it (8.57); that the tournament is one is the caller\'s to say.',
        ]);
    }
}
