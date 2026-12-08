<?php

declare(strict_types=1);

namespace GeorgianTax\Domain\Event;

/**
 * What 161¹'s exceptions name that `AssetType` does not: the caller says it. A passenger car (8703)
 * is `AssetType::Car`, a flat or house `AssetType::Dwelling`, land `AssetType::Land`.
 */
enum ForcedSaleItem
{
    /** A motorcycle of HS 8711, a moped included (161¹.1.გ). */
    case Motorcycle;

    /** A motor vehicle other than a passenger car — a lorry, a bus (161¹.2.გ, "ავტოსატრანსპორტო საშუალება"). */
    case MotorVehicle;

    /** Agricultural machinery (161¹.2.დ, "სასოფლო-სამეურნეო ტექნიკა"). */
    case AgriculturalMachinery;
}
