<?php

declare(strict_types=1);

namespace GeorgianTax\Domain\Event;

/**
 * VAT 161.1.გ–დ — a `Sell` of foreign goods bought in a customs warehouse (164¹.4) or from a
 * free-industrial-zone company (164¹.5) and then released into free circulation by the buyer.
 * $import is that release, as its own `Import` event: its VAT is paid at customs on the import
 * amount (164¹.4–5.ა, გ), and the buyer reverse-charges the rest (161.2.გ, 161.3.გ–დ). Give the
 * import's `dutiesAndFees` (excise, import tax and fees, 164¹.2.ა), as the difference needs them.
 */
final readonly class WarehousePurchase
{
    public function __construct(
        public WarehouseSource $from,
        public Import $import,
    ) {}
}
