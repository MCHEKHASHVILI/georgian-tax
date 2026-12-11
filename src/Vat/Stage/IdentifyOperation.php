<?php

declare(strict_types=1);

namespace GeorgianTax\Vat\Stage;

use Closure;
use GeorgianTax\Domain\Asset\AssetType;
use GeorgianTax\Domain\Event\ForcedSale;
use GeorgianTax\Domain\Event\ForcedSaleItem;
use GeorgianTax\Domain\Event\ForcedSaleKind;
use GeorgianTax\Domain\Event\Gift;
use GeorgianTax\Domain\Event\Import;
use GeorgianTax\Domain\Event\Pay;
use GeorgianTax\Domain\Event\SelfSupply;
use GeorgianTax\Domain\Event\Sell;
use GeorgianTax\Domain\Event\TemporaryAdmission;
use Mchekhashvili\Money\Money;
use GeorgianTax\Domain\Party\PartyKind;
use GeorgianTax\Domain\Party\Status;
use Mchekhashvili\TaxLegislation\Engine\Outcome\Outcome;
use Mchekhashvili\TaxLegislation\Law\Article;
use Mchekhashvili\TaxLegislation\Law\Citation;
use GeorgianTax\Vat\Supply;

/**
 * Is this a taxable operation at all (Art. 159)? A supply of goods or services by a taxable person
 * for consideration, an import, or one of the deemed supplies of Art. 160.3 and 160¹.2.
 */
#[Article('159', 'Taxable operations')]
final class IdentifyOperation implements Stage
{
    public function handle(Supply $s, Closure $next): Outcome
    {
        $event = $s->event;

        return match (true) {
            $event instanceof Import => $next($s),
            $event instanceof TemporaryAdmission => $s->notTaxable(new Citation('160²'), 'VAT is charged on import, release into free circulation (160²); temporary admission is another customs procedure (8.48).'),
            $event instanceof SelfSupply => $this->selfSupply($s, $event, $next),
            $event instanceof Gift => $this->gift($s, $event, $next),
            $event instanceof Sell => $this->sale($s, $event, $next),
            $event instanceof Pay => $this->payment($s, $event, $next),
            default => $s->notTaxable($this, 'The event is not a supply of goods or services, nor an import.'),
        };
    }

    private function payment(Supply $s, Pay $pay, Closure $next): Outcome
    {
        if (!$pay->for->isSupply()) {
            return $s->notTaxable($this, "{$pay->for->name} is not consideration for a supply (employment and transfers are not economic activity, Art. 9.2, 158.4).");
        }

        if ($s->supplier()->kind === PartyKind::State) {
            return $s->notTaxable(new Citation('158.4.ბ'), 'A state body acting as an authority is not a taxable person.');
        }

        return $next($s);
    }

    /** 158.2.ბ–158.3 — one-off sales are not economic activity, except a non-residential building. */
    private function sale(Supply $s, Sell $sale, Closure $next): Outcome
    {
        if (($forced = $s->forcedSale()) !== null) {
            return $this->forcedSale($s, $sale, $forced, $next);
        }

        if ($s->collateral() !== null) {
            return $this->collateral($s, $sale, $next);
        }

        if ($s->warehousePurchase() !== null) {
            return $next($s); // 161.1.გ–დ: reverse-charged by the buyer, whoever sold (164¹.4 says "a person")
        }

        $seller = $s->supplier();
        $alwaysEconomic = $sale->asset->type === AssetType::RealEstate;

        if ($alwaysEconomic) {
            return $next($s);
        }

        $privateSale = $seller->kind === PartyKind::Individual
            || ($seller->kind === PartyKind::IndividualEntrepreneur && !$sale->asset->countsAsBusinessAssetOn($sale->on));

        return $privateSale
            ? $s->notTaxable(new Citation('158.2.ბ'), "An individual's one-off sale of personal property is not economic activity.")
            : $next($s);
    }

    /**
     * 161¹.1–2 — a forced sale is taxed under 161¹ whoever owns the goods, save for the exceptions
     * 161¹ lists. An insolvency estate sold as one complex has none (161¹.2).
     */
    private function forcedSale(Supply $s, Sell $sale, ForcedSale $forced, Closure $next): Outcome
    {
        $type = $sale->asset->type;
        $owner = $s->supplier();

        if ($forced->kind === ForcedSaleKind::Enforcement) {
            $exception = match (true) {
                $type === AssetType::Dwelling => ['161¹.1.ა', 'A flat or house sold to collect a debt is not taxed.'],
                $type === AssetType::Land => ['161¹.1.ბ', 'Land sold to collect a debt is not taxed.'],
                $type === AssetType::Car || $forced->item === ForcedSaleItem::Motorcycle
                    => ['161¹.1.გ', 'A passenger car (8703) or a motorcycle or moped (8711) sold to collect a debt is not taxed.'],
                $owner->kind === PartyKind::Individual
                    => ['161¹.1.დ', "An individual's property (not an individual entrepreneur's) sold to collect a debt is not taxed."],
                default => null,
            };
        } elseif ($forced->asWhole) {
            $exception = null;
        } else {
            if ($forced->item === ForcedSaleItem::Motorcycle) {
                return $s->unresolved(new Citation('161¹.2.გ'), 'Whether a motorcycle is a motor vehicle ("ავტოსატრანსპორტო საშუალება") the Code does not define: tag it ForcedSaleItem::MotorVehicle if it is one, or leave the item out if not.');
            }

            $exception = match (true) {
                $type === AssetType::Dwelling && $owner->kind === PartyKind::IndividualEntrepreneur
                    => ['161¹.2.ა', "An individual entrepreneur's flat or house sold out of the insolvency estate is not taxed."],
                $type === AssetType::Land => ['161¹.2.ბ', 'Land sold out of the insolvency estate is not taxed.'],
                $type === AssetType::Car || $forced->item === ForcedSaleItem::MotorVehicle
                    => ['161¹.2.გ', 'A motor vehicle sold out of the insolvency estate is not taxed.'],
                $forced->item === ForcedSaleItem::AgriculturalMachinery
                    => ['161¹.2.დ', 'Agricultural machinery sold out of the insolvency estate is not taxed.'],
                default => null,
            };
        }

        return $exception === null
            ? $next($s)
            : $s->notTaxable(new Citation($exception[0]), $exception[1]);
    }

    /**
     * 161.1.ბ — collateral passing into the creditor's ownership is reverse-charged whoever gave it:
     * 161.6.ბ leaves out only an individual's land with the flat or house on it, which it would not
     * need to if an individual's one-off transfer (158.2.ბ) were outside 161.1.ბ. "ფიზიკური პირი"
     * there includes an individual entrepreneur (161¹.1.დ names the entrepreneur when it means to
     * leave one out). Land alone is exempt (171.1.გ), and so not reverse-charged either (161.6.ა).
     */
    private function collateral(Supply $s, Sell $sale, Closure $next): Outcome
    {
        $owner = $s->supplier()->kind;

        return $sale->asset->type === AssetType::Dwelling && in_array($owner, [PartyKind::Individual, PartyKind::IndividualEntrepreneur], true)
            ? $s->notTaxable(new Citation('161.6.ბ'), "An individual's land with the flat or house on it, taken over by a creditor, is not reverse-charged.")
            : $next($s);
    }

    /** 160.3.ა — a free supply is taxed only if input VAT was credited; samples and gifts ≤ 50 GEL are not (157.ი). */
    private function gift(Supply $s, Gift $gift, Closure $next): Outcome
    {
        if (!$s->supplier()->is(Status::VatPayer)) {
            return $s->notTaxable(new Citation('160.3.ა'), 'A free supply by someone who credited no input VAT is not a supply for consideration.');
        }

        if ($gift->recipient->isIndividual() && $gift->value->lessThanOrEqual($s->threshold('gift_to_person'))) {
            return $s->notTaxable(new Citation('157.ი'), 'A gift worth 50 GEL or less a year to one person is not a supply.');
        }

        return $next($s);
    }

    private function selfSupply(Supply $s, SelfSupply $self, Closure $next): Outcome
    {
        if ($self->reason->needsCreditedInput() && !$self->inputVatCredited) {
            return $s->notTaxable(new Citation($self->reason->value), 'No input VAT was credited, so there is no deemed supply.');
        }

        return $next($s);
    }
}
