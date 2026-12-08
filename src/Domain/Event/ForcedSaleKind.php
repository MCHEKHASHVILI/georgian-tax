<?php

declare(strict_types=1);

namespace GeorgianTax\Domain\Event;

/** Why goods are sold against their owner's will, as VAT 161¹ tells the cases apart. */
enum ForcedSaleKind
{
    /**
     * 161¹.1 — sold (by auction, direct sale or otherwise) to secure the collection of a tax debt, or
     * to collect another money claim. Not a criminal or administrative sanction: 161¹.1 leaves those
     * out, so a sale to collect a fine is not a `ForcedSale` at all.
     */
    case Enforcement;

    /**
     * 161¹.2 — the insolvency estate sold (by auction, direct sale or otherwise) under the Law on
     * Rehabilitation and the Collective Satisfaction of Creditors.
     */
    case Insolvency;

    public function article(): string
    {
        return match ($this) {
            self::Enforcement => '161¹.1',
            self::Insolvency => '161¹.2',
        };
    }
}
