<?php

declare(strict_types=1);

namespace GeorgianTax\Vat;

use Mchekhashvili\TaxLegislation\Contracts\TaxableEvent;
use GeorgianTax\Engine\Tax;
use Mchekhashvili\TaxLegislation\Engine\TaxReport;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Container\Container;
use GeorgianTax\Ledger\YearToDate;
use GeorgianTax\Vat\Exemption as E;
use GeorgianTax\Vat\Place as P;
use GeorgianTax\Vat\Rule as R;

/**
 * VAT as one stage of the engine, and a pipeline of its own:
 *
 *   RefundTaxFree         Art. 181.5–7   VAT back to a foreign citizen taking goods out of Georgia
 *   ApportionInput        Art. 177       mixed-use input VAT: the month's credit, the year's correction, fixed assets
 *   IdentifyOperation     Art. 158–160³  a supply, an import, or a deemed supply?
 *   ResolvePlaceOfSupply  Art. 162–162¹  supplied in Georgia?
 *   ApplyExemptions       Art. 170–173   exempt with credit, without credit, or exempt import (none for 161¹, 161.1.გ–დ)
 *   ApplyLiability        Art. 161–161¹, 165, 168   who pays, and when
 *
 * A refund is the original assessment reversed in proportion (Art. 179 adjustment).
 */
final class Vat extends Tax
{
    public function __construct(
        Container $container,
        Config $config,
        private readonly YearToDate $ledger,
    ) {
        parent::__construct($container, $config);
    }

    public function name(): string
    {
        return Supply::TAX;
    }

    protected function stages(): array
    {
        return [
            Stage\RefundTaxFree::class,
            Stage\ApportionInput::class,
            Stage\IdentifyOperation::class,
            Stage\ResolvePlaceOfSupply::class => [
                P\GoodsLocation::class,
                P\ImmovableProperty::class,
                P\WherePerformed::class,
                P\ConsumerLocation::class,
                P\BusinessCustomer::class,
                P\SupplierLocation::class,
            ],
            Stage\ApplyExemptions::class => [
                E\ExemptImports::class,
                E\Export::class,
                E\PartyExemptions::class,
                E\ExemptCategories::class,
            ],
            Stage\ApplyLiability::class => [
                R\ImportVat::class,
                R\ForcedSaleVat::class,
                R\CollateralReverseCharge::class,
                R\WarehouseReverseCharge::class,
                R\ReverseCharge::class,
                R\ForeignSupplierToConsumer::class,
                R\RegisteredSupplier::class,
                R\ObligedFromFirstSupply::class,
                R\RegistrationThreshold::class,
            ],
        ];
    }

    protected function subject(TaxableEvent $event, ?TaxReport $report): object
    {
        return new Supply($event, $this->ledger, $this->rateTable(), $this->thresholdTable(), $report?->amountOf('excise', 'import'));
    }
}
