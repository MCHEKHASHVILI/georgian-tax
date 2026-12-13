<?php

declare(strict_types=1);

namespace GeorgianTax\Vat\Stage;

use Closure;
use GeorgianTax\Domain\Event\TaxFreeExport;
use GeorgianTax\Engine\LawTables;
use GeorgianTax\Vat\Supply;
use Mchekhashvili\TaxLegislation\Engine\Outcome\Collection;
use Mchekhashvili\TaxLegislation\Engine\Outcome\Levied;
use Mchekhashvili\TaxLegislation\Engine\Outcome\NotTaxable;
use Mchekhashvili\TaxLegislation\Engine\Outcome\Outcome;
use Mchekhashvili\TaxLegislation\Engine\Outcome\Taxable;
use Mchekhashvili\TaxLegislation\Law\Article;
use Mchekhashvili\TaxLegislation\Law\Citation;

/**
 * A citizen of a foreign country taking goods bought in Georgia out of Georgia's territory may have
 * back the VAT paid on them (181.5), when (181.6):
 *
 *   ა  the purchase has a special receipt issued by an authorized seller;
 *   ბ  the goods leave within 3 months of their purchase, and the goods on the one receipt are worth
 *      more than 200 GEL without VAT.
 *
 * The stages after this one assess the purchase as it was — its day's rate, the seller's status, its
 * exemptions — and this one answers with the refund of what that charged, or of `vatPaid` when the
 * receipt's VAT is given: a negative `Levied` for the shopper, dated the export day. The 3 months are
 * the period `181.6.ბ` (`vat.periods`) and the 200 GEL the threshold `tax_free_receipt`, both read on
 * the export day, so an amending law changes them without code. The worth is the purchase's price,
 * which a `Sell` gives without VAT (164).
 *
 * The Minister of Finance sets the procedure, the criteria an authorized seller meets, and the goods
 * 181.5–6 do not reach (181.7); none of it is in `docs/law`, so the seller's authorization is the
 * caller's (`specialReceipt`), as is the list (`excludedByMinister`). The shopper's citizenship is
 * `Party::$citizenship`; a citizen of Georgia ('GE') gets no refund.
 */
#[Article('181.5', 'VAT refund to a foreign citizen on goods taken out of Georgia')]
final class RefundTaxFree implements Stage
{
    public function __construct(private readonly LawTables $tables) {}

    public function handle(Supply $s, Closure $next): Outcome
    {
        $event = $s->event;

        if (!$event instanceof TaxFreeExport) {
            return $next($s);
        }

        $shopper = $event->shopper();
        $bought = $event->purchase->on->format('Y-m-d');

        if (!$shopper->isIndividual() || $shopper->citizenship === 'GE') {
            return $this->none('181.5', $shopper->isIndividual()
                ? 'Only a citizen of a foreign country has the VAT back on goods taken out of Georgia; the shopper is a citizen of Georgia.'
                : 'Only a citizen of a foreign country — a person — has the VAT back on goods taken out of Georgia.');
        }

        if (!$event->specialReceipt) {
            return $this->none('181.6.ა', 'The VAT is refunded only on a special receipt issued by an authorized seller.');
        }

        if ($event->excludedByMinister) {
            return $this->none('181.7', "The goods are on the Minister of Finance's list of goods 181.5–6 do not reach.");
        }

        $period = $this->tables->periods($event->date())->of(Supply::TAX, '181.6.ბ');

        if ($period === null) {
            return $this->none('181.6.ბ', "No period for taking the goods out (181.6.ბ) is in force on {$event->exportedOn->format('Y-m-d')}.");
        }

        if (!$event->inTime($period)) {
            return $this->none('181.6.ბ', "Taken out on {$event->exportedOn->format('Y-m-d')}, after the last day {$event->lastDay($period)->format('Y-m-d')} — "
                . "{$period->describe()} from the purchase on $bought.");
        }

        $worth = $event->purchase->price;
        $floor = $s->thresholds->threshold(Supply::TAX, 'tax_free_receipt', $event->date());

        if (!$worth->greaterThan($floor)) {
            return $this->none('181.6.ბ', "The receipt's goods are worth $worth without VAT, not more than $floor.");
        }

        if ($event->vatPaid === null) {
            $charged = $next(new Supply($event->purchase, $s->ledger, $s->rates, $s->thresholds));

            if (!$charged instanceof Taxable || $charged->amount->isZero()) {
                return $this->none('181.5', "No VAT was charged on the purchase on $bought ({$charged->basis()->ref}), so there is nothing to refund.");
            }

            $paid = $charged->amount;
            $how = "$paid VAT charged on the purchase on $bought ({$charged->basis()->ref})";
        } elseif ($event->vatPaid->isZero()) {
            return $this->none('181.5', "No VAT was paid on the purchase on $bought, so there is nothing to refund.");
        } else {
            $paid = $event->vatPaid;
            $how = "$paid VAT paid on the purchase on $bought, as the receipt gives it";
        }

        $refund = $paid->negated();
        $exported = $event->exportedOn->setTime(0, 0);

        return new Levied(
            Supply::TAX,
            $this->cite('181.5'),
            $shopper,
            1.0,
            'receipt',
            $refund,
            $refund,
            Collection::AtCustoms,
            $exported,
            [
                "$how: refunded to a citizen of {$shopper->citizenship} taking the goods out of Georgia (181.5).",
                "A special receipt of an authorized seller (181.6.ა); goods worth $worth without VAT, more than $floor (181.6.ბ).",
                "Taken out on {$exported->format('Y-m-d')}, within {$period->describe()} of the purchase (last day {$event->lastDay($period)->format('Y-m-d')}, 181.6.ბ).",
                "Refunded under the Minister of Finance's procedure (181.7), which the Code does not hold; dated the day the goods left.",
            ],
        );
    }

    private function none(string $ref, string $reason): NotTaxable
    {
        return new NotTaxable(Supply::TAX, $this->cite($ref), "No refund. $reason");
    }

    private function cite(string $ref): Citation
    {
        return new Citation($ref, 'VAT refund to a foreign citizen on goods taken out of Georgia');
    }
}
