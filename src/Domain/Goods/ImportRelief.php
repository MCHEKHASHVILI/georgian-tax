<?php

declare(strict_types=1);

namespace GeorgianTax\Domain\Goods;

/**
 * Why an import may be relieved of import tax (Art. 199) and excise (Art. 194.5). One import can
 * carry one relief; each tax looks up its own article. The import tax value limits are thresholds
 * of the law (thresholdKey()); the once-a-day / once-a-month frequency limits, and the quantities
 * of the tobacco and alcohol allowances, are for the caller to check. The excise reliefs have no
 * value limit: 194.5.ბ–ბ² set quantities only. The passenger allowance, and the postal one's
 * uncapped clause, reach only the tobacco products and drinks they list (coversTobaccoOrAlcohol()).
 */
enum ImportRelief
{
    case Humanitarian;            // disaster relief, humanitarian aid
    case GrantFunded;             // under a grant agreement
    case ConcessionalCredit;      // grant element ≥ 25%
    case TravellerFood;           // ≤ 500 GEL and 30 kg of food, once a day
    case PersonalGoods;           // ≤ 500 GEL and 30 kg, once in 30 days
    case TravellerAllowance;      // tobacco and alcohol within the passenger allowance
    case ReturningResident;       // ≤ 15,000 GEL after 6+ months abroad, no vehicles (ch. 87)
    case ReturningDiplomat;       // a diplomat back from rotation: per family one vehicle, fridge, computer, TV
    case Relocation;              // moving to Georgia permanently, with one vehicle per family
    case PostalSmall;             // ≤ 300 GEL and 30 kg by post; tobacco and 4 l of alcohol uncapped
    case AirTravellerGoods;       // ≤ 3,000 GEL and 30 kg by air
    case BabyOrDiabeticFood;
    case AviationOrShipSupplies;
    case OilGasOperations;
    case ConfiscatedStateProperty;
    case RawTobacco;              // until 1 January 2028
    case TemporaryAdmission;
    case CustomsProcedure;        // transit, warehousing, re-export, duty-free
    case FreeZoneProduced;
    case ReturnedGoods;
    case CisFreeTradeOrigin;      // 1994 CIS free-trade agreement
    case CustomsDutyExempt;
    case FuelInVehicleTank;
    case DiplomaticMission;
    case DisabledAdaptedCar;
    case PharmaceuticalAlcohol;

    /** Art. 199 — import tax exemption, or null if this relief doesn't cover import tax. */
    public function importTaxArticle(): ?string
    {
        return match ($this) {
            self::Humanitarian => '199.ა',
            self::GrantFunded => '199.ბ',
            self::ConcessionalCredit => '199.გ',
            self::TravellerFood => '199.დ.ა',
            self::PersonalGoods => '199.დ.ბ',
            self::TravellerAllowance => '199.დ.გ–დ.გ¹',
            self::ReturningResident, self::ReturningDiplomat => '199.დ.დ',
            self::Relocation => '199.დ.ე',
            self::PostalSmall => '199.დ.ვ',
            self::AirTravellerGoods => '199.დ.ზ',
            self::BabyOrDiabeticFood => '199.ე',
            self::AviationOrShipSupplies => '199.ვ',
            self::OilGasOperations => '199.ზ',
            self::ConfiscatedStateProperty => '199.თ',
            self::RawTobacco => '199.ი',
            self::TemporaryAdmission => '199.კ–კ²',
            self::CustomsProcedure => '199.ლ',
            self::FreeZoneProduced => '199.მ',
            self::ReturnedGoods => '199.ნ',
            self::CisFreeTradeOrigin => '199.რ',
            self::CustomsDutyExempt => '199.ს',
            default => null,
        };
    }

    /** Art. 194.5 — excise exemption (without credit), or null. */
    public function exciseArticle(): ?string
    {
        return match ($this) {
            self::TravellerAllowance => '194.5.ბ–ბ²',
            self::PostalSmall => '194.5.ბ¹',
            self::FuelInVehicleTank => '194.5.გ',
            self::AviationOrShipSupplies => '194.5.ე',
            self::OilGasOperations => '194.5.ვ',
            self::ReturningDiplomat, self::Relocation => '194.5.თ', // passenger cars only
            self::ReturnedGoods => '194.5.ი',
            self::DiplomaticMission => '194.5.კ',
            self::DisabledAdaptedCar => '194.5.ლ¹',
            self::PharmaceuticalAlcohol => '194.5.მ',
            self::ConfiscatedStateProperty => '194.5.ო',
            default => null,
        };
    }

    /**
     * The import tax threshold (resources/law/thresholds.php, or the database) holding the customs
     * value above which this relief stops applying, or null if it has none — as consolidated,
     * 500 GEL under 199.დ.ა and დ.ბ, 15,000 under დ.დ, 300 under დ.ვ, 3,000 under დ.ზ. A returning
     * diplomat's vehicle, fridge, computer and TV are relieved "in addition" (199.დ.დ), uncapped.
     */
    public function thresholdKey(): ?string
    {
        return match ($this) {
            self::TravellerFood => 'traveller_food',
            self::PersonalGoods => 'personal_goods',
            self::ReturningResident => 'returning_resident',
            self::PostalSmall => 'postal_goods',
            self::AirTravellerGoods => 'air_traveller_goods',
            default => null,
        };
    }

    /**
     * Whether the goods are among the tobacco products and alcoholic drinks a passenger (199.დ.გ–დ.გ¹,
     * 194.5.ბ, ბ²) or a parcel (199.დ.ვ's second clause, 194.5.ბ¹) brings in under these reliefs;
     * false for every other relief. The tobacco lists are the same in all four: cigarettes, cigars
     * and cigarillos (2402), other tobacco products but raw tobacco (2403; 2401 is raw tobacco),
     * 2404 11 000 00 and its capsules, 2404 12 000 00 and 2404 19 900 00 — the rest of 2404 is not
     * listed. The drinks: alcoholic drinks of every kind — beer, wine, vermouth, other fermented
     * drinks and spirits (2203–2206, 2208). The passenger's lists (199.დ.გ¹, 194.5.ბ²) also name
     * undenatured ethyl alcohol of 80% and over (2207 10), which is not a drink, so a parcel's
     * "4 litres of alcoholic drink" leaves it out. The quantities are the caller's to check.
     */
    public function coversTobaccoOrAlcohol(Commodity $goods): bool
    {
        $listed = match ($this) {
            self::TravellerAllowance => [...self::TOBACCO, ...self::DRINKS, '220710'],
            self::PostalSmall => [...self::TOBACCO, ...self::DRINKS],
            default => [],
        };

        foreach ($listed as $prefix) {
            if ($goods->startsWith($prefix)) {
                return true;
            }
        }

        return false;
    }

    private const array TOBACCO = ['2402', '2403', '240411', '240412', '24041990'];

    private const array DRINKS = ['2203', '2204', '2205', '2206', '2208'];

    /** Art. 199.ი — the raw tobacco relief ends on 1 January 2028. */
    public function validUntil(): ?string
    {
        return $this === self::RawTobacco ? '2028-01-01' : null;
    }
}
