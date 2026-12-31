<?php

declare(strict_types=1);

namespace GeorgianTax\IncomeTax\Exemption;

use GeorgianTax\Domain\Event\GamblingActivity;
use GeorgianTax\Domain\Income\IncomeKind;
use GeorgianTax\Domain\Income\PreStatusProfit;
use GeorgianTax\Domain\Party\Status;
use Mchekhashvili\TaxLegislation\Engine\Outcome\Exempt;
use GeorgianTax\IncomeTax\Assessment;
use Mchekhashvili\TaxLegislation\Law\Citation;

/**
 * Dividends and interest released by who pays them:
 *   23.8    dividend from an international company;
 *   23².2   dividend from a convertible virtual asset trading platform or its related broker, paid from
 *           1 February 2027 (Law №1975-VIმს-XIმპ) — out of the profit of the activity 23² permits, which is
 *           the caller's to keep apart — but not out of the net profit of a reporting period before the
 *           status was granted (309.148, `PreStatusProfit`), which the Dividend rule withholds;
 *   23¹.9   dividend from an investment company to an individual or non-resident;
 *   130.4¹  dividend from an agricultural cooperative, until 2028;
 *   130.7   dividend from a free-industrial-zone company;
 *   130.8   dividend of a bank or lender from 2023+ profits;
 *   130.9   dividend of a gaming-hall or online gambling organizer from 2025+ profits of that part of its
 *           activity (`gamblingPart`, taxed at 98.6) — not an online totalizator's, nor its other profit;
 *   131.5   interest from a licensed financial institution, unless the recipient is one too;
 *   131.9   interest from a free-industrial-zone company.
 */
final class PassiveIncomeExemptions implements Exemption
{
    /** The day 23² takes effect (Law №1975-VIმს-XIმპ of 10.12.2026). */
    private const string VIRTUAL_ASSETS_FROM = '2027-02-01';

    public function exempts(Assessment $a): ?Exempt
    {
        $profitYear = $a->payment()?->profitYear;

        if ($a->is(IncomeKind::Dividend)) {
            return match (true) {
                $a->payerIs(Status::InternationalCompany) => $a->exempt(new Citation('23.8'), 'Dividends from an international company are exempt.'),
                $a->payerIs(Status::InvestmentCompany) => $a->exempt(new Citation('23¹.9'), 'Dividends from an investment company are exempt.'),
                ($a->payerIs(Status::VirtualAssetPlatform) || $a->payerIs(Status::VirtualAssetBroker)) && !$a->before(self::VIRTUAL_ASSETS_FROM)
                    && $this->ofTheRegime($a)
                    => $a->exempt(new Citation('23².2'), 'Dividends from a virtual asset trading platform or its related broker, out of the profit of the activity 23² permits, are exempt.'),
                $a->payerIs(Status::AgriculturalCooperative) && $a->before('2028-01-01')
                    => $a->exempt(new Citation('130.4¹'), 'Dividends from an agricultural cooperative are exempt until 2028.'),
                $a->payerIs(Status::FreeIndustrialZone) => $a->exempt(new Citation('130.7'), 'Dividends from a free-industrial-zone company are exempt.'),
                $a->payerIs(Status::CreditInstitution) && $profitYear !== null && $profitYear >= 2023
                    => $a->exempt(new Citation('130.8'), "A bank's or lender's dividends from 2023+ profits are exempt."),
                $a->payerIs(Status::GamblingOrganizer) && $profitYear !== null && $profitYear >= 2025
                    && $this->taxedAt986($a->payment()?->gamblingPart)
                    => $a->exempt(new Citation('130.9'), sprintf(
                        "A dividend from %s's 2025+ profit, taxed at 98.6, is exempt.",
                        $a->payment()->gamblingPart->describe(),
                    )),
                default => null,
            };
        }

        if ($a->is(IncomeKind::Interest)) {
            return match (true) {
                $a->payerIs(Status::LicensedFinancialInstitution) && !$a->taxpayer()->is(Status::LicensedFinancialInstitution)
                    => $a->exempt(new Citation('131.5'), 'Interest from a licensed financial institution is exempt.'),
                $a->payerIs(Status::FreeIndustrialZone) => $a->exempt(new Citation('131.9'), 'Interest from a free-industrial-zone company is exempt.'),
                default => null,
            };
        }

        return null;
    }

    /** Art. 309.148 — 23².2 does not reach a dividend out of the profit of a period before the status (nor, as unsettled, of its period). */
    private function ofTheRegime(Assessment $a): bool
    {
        $pay = $a->payment();

        return $pay === null || in_array(
            PreStatusProfit::of($pay, Status::VirtualAssetPlatform, Status::VirtualAssetBroker),
            [PreStatusProfit::After, PreStatusProfit::NotGiven],
            true,
        );
    }

    /** Art. 130.9 — a gaming hall's or online gambling's part, the profit 98.6 taxes; an online totalizator's is 309.16's. */
    private function taxedAt986(?GamblingActivity $part): bool
    {
        return $part === GamblingActivity::GamingHall || $part === GamblingActivity::OnlineGambling;
    }
}
