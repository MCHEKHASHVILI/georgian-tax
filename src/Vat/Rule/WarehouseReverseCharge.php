<?php

declare(strict_types=1);

namespace GeorgianTax\Vat\Rule;

use GeorgianTax\Domain\Event\WarehouseSource;
use GeorgianTax\Domain\Income\SupplyCategory;
use GeorgianTax\Vat\Exemption\ExemptCategories;
use GeorgianTax\Vat\Exemption\ExemptImports;
use GeorgianTax\Vat\Supply;
use Mchekhashvili\TaxLegislation\Engine\Outcome\Collection;
use Mchekhashvili\TaxLegislation\Engine\Outcome\Outcome;
use Mchekhashvili\TaxLegislation\Law\Article;
use Mchekhashvili\TaxLegislation\Law\Citation;

/**
 * Foreign goods bought in a customs warehouse (161.1.გ, 164¹.4) or from a free-industrial-zone
 * company (161.1.დ, 164¹.5) and released into free circulation: the one releasing them, the buyer,
 * is the tax agent (161.2.გ). The import's own VAT is the `Import` event's, on the import amount.
 *
 *   import and supply both taxed      the positive difference of the purchase price over the import amount (161.3.გ.ა, დ.ა)
 *   import exempt, supply taxed       the whole purchase price (161.3.გ.ბ, დ.ბ)
 *   supply exempt                     nothing reverse-charged (161.6.ა); a taxed import pays at customs only (164¹.4–5.გ)
 *
 * Whether the import is exempt is 173's (the `Import`'s `goods`); whether the supply is, 170–172's
 * for the same category — 172.4.რ, the customs warehouse's own exemption, excepts 164¹.4. A
 * registered buyer charges it too (161.5 is collateral's alone), and credits it. The import amount
 * is read as the import's taxable amount (164¹.1–2), so it needs the import's duties. How and when
 * it is paid the Minister of Finance's order sets (161.4), which `docs/law` does not hold.
 */
#[Article('161.1.გ–დ', 'Reverse charge')]
final class WarehouseReverseCharge implements Rule
{
    public function assess(Supply $s): ?Outcome
    {
        $purchase = $s->warehousePurchase();
        $buyer = $s->customer();

        if ($purchase === null || $buyer === null) {
            return null;
        }

        $from = $purchase->from;
        $l = $from->letter();
        $import = $purchase->import;
        $category = $import->goods === SupplyCategory::CustomsWarehouseGoods ? null : $import->goods;
        $importExemption = ExemptImports::rowFor($category);
        $supplyExemption = ExemptCategories::rowFor($category);

        if ($supplyExemption !== null) {
            [$article, $reason, $withCredit] = $supplyExemption;
            $because = $importExemption !== null
                ? "and its import is exempt too ({$importExemption[0]})"
                : "and the import's VAT is paid at customs on the import amount alone ({$from->importArticle()}.გ)";
            $text = "$reason — the supply is exempt, so the goods bought {$from->describe()} are not reverse-charged (161.6.ა), $because.";

            return $withCredit ? $s->exemptWithCredit(new Citation($article), $text) : $s->exempt(new Citation($article), $text);
        }

        $notes = [
            "{$buyer->id} releases the goods into free circulation and charges the VAT (161.2.გ).",
            "The procedure and the day of payment are the Minister of Finance's order's (161.4), which is not modelled: the due date shown is the 15th of the next month (168.4).",
        ];

        if ($from === WarehouseSource::FreeIndustrialZone) {
            $notes[] = "The free-industrial-zone company's VAT duties on its supply to the importer are deemed met (164¹.5, note).";
        }

        if ($importExemption !== null) {
            return $s->charged(new Citation($from->value, 'Reverse charge'), Collection::ReverseCharge, [
                "Its import is exempt ({$importExemption[0]}), its supply is not: the whole purchase price is reverse-charged (161.3.$l.ბ, {$from->importArticle()}.ბ).",
                ...$notes,
            ], $buyer);
        }

        if (!$import->dutiesGiven()) {
            return $s->unresolved(new Citation("161.3.$l.ა"), "The import amount (164¹.1–2) includes the excise, import tax and fees of the import (164¹.2.ა): give the Import's dutiesAndFees, zero if there are none.");
        }

        $importAmount = $import->taxableAmount();

        if ($s->base()->isZero()) {
            return $s->notTaxable(new Citation("161.3.$l.ა"), "The purchase price {$s->event->price} is not above the import amount $importAmount: no positive difference to reverse-charge, and the import's VAT is paid at customs.");
        }

        return $s->charged(new Citation($from->value, 'Reverse charge'), Collection::ReverseCharge, [
            "The purchase price {$s->event->price} less the import amount $importAmount (161.3.$l.ა; 164¹.1–2), on which VAT is paid at customs ({$from->importArticle()}.ა).",
            ...$notes,
        ], $buyer);
    }
}
