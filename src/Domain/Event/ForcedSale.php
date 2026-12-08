<?php

declare(strict_types=1);

namespace GeorgianTax\Domain\Event;

use GeorgianTax\Domain\Party\Party;
use InvalidArgumentException;

/**
 * VAT 161¹ — a `Sell` carried out against the owner's will: to collect a tax debt or another money
 * claim (161¹.1), or of an insolvency estate (161¹.2). Such a sale is taxed under 161¹ whether or
 * not the owner is a VAT payer, the price includes the VAT (161¹.3.ა), and no exemption of the Code
 * reaches it (161¹.3.ბ) — only 161¹'s own exceptions. The person carrying out the sale pays the VAT
 * into the budget in the owner's name.
 */
final readonly class ForcedSale
{
    public function __construct(
        public ForcedSaleKind $kind,
        /** The authorized person carrying out the sale — a bailiff, the tax authority, an insolvency administrator. */
        public Party $by,
        /** 161¹.2 — the insolvency estate sold as one complex: none of 161¹.2.ა–დ's exceptions applies. */
        public bool $asWhole = false,
        /** A motorcycle, another motor vehicle or agricultural machinery, which `AssetType` does not tell. */
        public ?ForcedSaleItem $item = null,
    ) {
        if ($asWhole && $kind !== ForcedSaleKind::Insolvency) {
            throw new InvalidArgumentException('Only an insolvency estate is sold as a whole (161¹.2).');
        }
    }
}
