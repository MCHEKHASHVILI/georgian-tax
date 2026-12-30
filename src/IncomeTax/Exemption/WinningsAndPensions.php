<?php

declare(strict_types=1);

namespace GeorgianTax\IncomeTax\Exemption;

use GeorgianTax\Domain\Income\IncomeKind;
use Mchekhashvili\Money\Money;
use Mchekhashvili\TaxLegislation\Engine\Outcome\Exempt;
use GeorgianTax\IncomeTax\Assessment;
use GeorgianTax\IncomeTax\Rule\Withholding\Winnings;
use Mchekhashvili\TaxLegislation\Law\Citation;

/**
 *   82.1.ღ   a lottery win of 1,000 GEL or less;
 *   82.1.ძ¹  foreign citizens' winnings and withdrawals from online gambling;
 *   82.1.ძ²  a foreign citizen's income from an international gambling tournament whose prize fund
 *            exceeds 3,000,000 GEL (Law №1904/5-VIმს-XIმპ);
 *   82.1.ბ⁴.ა private pension contributions by or for a participant, up to 6,000 GEL a year.
 */
final class WinningsAndPensions implements Exemption
{
    public function exempts(Assessment $a): ?Exempt
    {
        if ($a->is(IncomeKind::LotteryWin) && $a->income()->lessThanOrEqual($a->threshold('lottery_win'))) {
            return $a->exempt(new Citation('82.1.ღ'), 'A lottery win of 1,000 GEL or less is exempt.');
        }

        if ($a->is(IncomeKind::GamingAccountWithdrawal) && $a->taxpayer()->citizenship !== 'GE') {
            return $a->exempt(new Citation('82.1.ძ¹'), "Foreign citizens' online gambling winnings are exempt.");
        }

        $prizeFund = $a->payment()?->prizeFund;

        if ($a->is(IncomeKind::InternationalTournamentWin) && $a->taxpayer()->citizenship !== 'GE'
            && !$a->before(Winnings::INTERNATIONAL_TOURNAMENTS_FROM)
            && $prizeFund !== null && $prizeFund->greaterThan($a->threshold('tournament_prize_fund'))) {
            return $a->exempt(new Citation('82.1.ძ²'), "A foreign citizen's win in an international gambling tournament whose prize fund exceeds 3,000,000 GEL is exempt.");
        }

        if ($a->is(IncomeKind::PrivatePensionContribution)
            && $a->ledger->received($a->taxpayer(), $a->year(), IncomeKind::PrivatePensionContribution)
                ->plus($a->income())->lessThanOrEqual($a->threshold('private_pension'))) {
            return $a->exempt(new Citation('82.1.ბ⁴.ა'), 'Private pension contributions up to 6,000 GEL a year are exempt.');
        }

        return null;
    }
}
