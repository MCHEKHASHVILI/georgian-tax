<?php

declare(strict_types=1);

namespace GeorgianTax\ProfitTax;

use Mchekhashvili\TaxLegislation\Contracts\TaxableEvent;
use GeorgianTax\Engine\Tax;
use Mchekhashvili\TaxLegislation\Engine\TaxReport;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Container\Container;
use GeorgianTax\Ledger\CompanyBooks;
use GeorgianTax\Ledger\YearToDate;
use GeorgianTax\ProfitTax\Exemption as E;
use GeorgianTax\ProfitTax\Rule as R;

/**
 * Profit tax as one stage of the engine, and a pipeline of its own:
 *
 *   CurrentPayment    Art. 155           a quarter of last year's tax, by 15 May, July, September and December
 *   AssessYear        Art. 97.12, 98.4   a bank or lender closing its year: 20% of the year's profit
 *   AssessGamblingMonth  Art. 97.9–9³, 98.5–6, 309.16   a gambling organizer closing its month
 *   AssessNonResidentYear  Art. 97.5, 97.11, 98.1   a non-resident company closing its year of property sales or rent from non-agents
 *   IdentifyOutflow   Art. 96–97   a resident company paying something out?
 *   exemptions        Art. 98¹.2, 98³.3, 99, 23¹   not a distribution, an exempt company, an untaxed gift
 *   rules             Art. 98, 98⁴, 23, 23²   representation over the limit, international company, virtual asset platform, 15%
 */
final class ProfitTax extends Tax
{
    public function __construct(
        Container $container,
        Config $config,
        private readonly YearToDate $ledger,
        private readonly CompanyBooks $books,
    ) {
        parent::__construct($container, $config);
    }

    public function name(): string
    {
        return Outflow::TAX;
    }

    protected function stages(): array
    {
        return [
            Stage\CurrentPayment::class,
            Stage\AssessYear::class,
            Stage\AssessGamblingMonth::class,
            Stage\AssessNonResidentYear::class,
            Stage\IdentifyOutflow::class,
            Stage\ApplyExemptions::class => [E\NotADistribution::class, E\ExemptCompanies::class, E\FreeSupplyExceptions::class],
            Stage\ApplyRules::class => [R\RepresentationOverLimit::class, R\InternationalCompany::class, R\VirtualAssetPlatform::class, R\StandardRate::class],
        ];
    }

    protected function subject(TaxableEvent $event, ?TaxReport $report): object
    {
        return new Outflow($event, $this->ledger, $this->rateTable(), $this->books);
    }
}
