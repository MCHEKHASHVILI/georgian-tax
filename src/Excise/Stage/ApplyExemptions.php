<?php

declare(strict_types=1);

namespace GeorgianTax\Excise\Stage;

use Closure;
use GeorgianTax\Domain\Event\Import;
use GeorgianTax\Domain\Event\Pay;
use GeorgianTax\Domain\Goods\Commodity;
use GeorgianTax\Domain\Goods\ImportRelief;
use GeorgianTax\Domain\Income\SupplyCategory;
use Mchekhashvili\TaxLegislation\Engine\Outcome\Outcome;
use GeorgianTax\Excise\Duty;
use GeorgianTax\Excise\Operation;
use Mchekhashvili\TaxLegislation\Law\Citation;

/**
 * Art. 194. Exempt with credit (194.6–7): exports, duty-free supplies, property seized for the
 * budget, treaty exemptions. Exempt without credit (194.5): the import reliefs — passenger and
 * postal allowances, fuel in the tank, diplomats and others — and electric left-hand-drive cars
 * and electric motorcycles (194.5.ლ). The 194.5 reliefs have no value limit: the passenger and
 * postal allowances (ბ–ბ²) are quantities, for the caller to check, of the tobacco products and
 * alcohol they list only (ImportRelief::coversTobaccoOrAlcohol()) — not a parcel's or a passenger's
 * other excise goods. 194.5.თ covers only a passenger car imported under 199.დ.დ (a returning
 * diplomat's) or დ.ე (relocation).
 */
final class ApplyExemptions implements Stage
{
    public function handle(Duty $d, Closure $next): Outcome
    {
        $c = $d->commodity;
        $event = $d->event;

        if ($d->operation === Operation::Export) {
            return $d->exemptWithCredit(new Citation('194.6.ა'), 'Exported excise goods — no excise, credit kept.');
        }

        if ($event instanceof Pay) {
            $withCredit = match ($event->supply) {
                SupplyCategory::DutyFree => '194.6.ბ',
                SupplyCategory::PropertySeizedForBudget => '194.6.გ',
                SupplyCategory::UnderTreaty => '194.7',
                default => null,
            };

            if ($withCredit !== null) {
                return $d->exemptWithCredit(new Citation($withCredit), 'Exempt with credit.');
            }
        }

        if (($c->isPassengerCar() && $c->electric && !$c->rightHandDrive) || ($c->isMotorcycle() && $c->electric)) {
            return $d->exempt(new Citation('194.5.ლ'), 'Electric left-hand-drive cars and electric motorcycles are exempt.');
        }

        if ($event instanceof Import && ($relief = $event->relief) !== null && ($article = $relief->exciseArticle()) !== null
            && self::covers($relief, $c)) {
            return $d->exempt(new Citation($article), "Import relief: {$relief->name}.");
        }

        return $next($d);
    }

    private static function covers(ImportRelief $relief, Commodity $c): bool
    {
        return match ($relief) {
            ImportRelief::TravellerAllowance, ImportRelief::PostalSmall => $relief->coversTobaccoOrAlcohol($c), // 194.5.ბ–ბ²
            ImportRelief::ReturningDiplomat, ImportRelief::Relocation => $c->isPassengerCar(),                   // 194.5.თ
            default => true,
        };
    }
}
