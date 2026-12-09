<?php

declare(strict_types=1);

namespace GeorgianTax\Domain\Event;

use Mchekhashvili\Money\Money;

/**
 * VAT 161.1.ბ — a `Sell` in which the goods given as security for a contractual obligation pass into
 * the creditor's ownership. The creditor (the `Sell`'s buyer) is the tax agent (161.2.ბ) and charges
 * the VAT on the goods' market price without VAT (161.3.ბ), whatever the debt settled by them.
 */
final readonly class Collateral
{
    public function __construct(
        /** The market price of the goods taken over, without VAT (161.3.ბ). */
        public Money $marketPrice,
    ) {}
}
