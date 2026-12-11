<?php

declare(strict_types=1);

namespace GeorgianTax\Domain\Event;

/** VAT 161.1.გ–დ — where foreign goods bought before their release into free circulation were bought. */
enum WarehouseSource: string
{
    /** 161.1.გ, 164¹.4 — from a person, in a customs warehouse. */
    case CustomsWarehouse = '161.1.გ';
    /** 161.1.დ, 164¹.5 — from a free-industrial-zone company. */
    case FreeIndustrialZone = '161.1.დ';

    /** The article of 164¹ that sets the case out. */
    public function importArticle(): string
    {
        return match ($this) {
            self::CustomsWarehouse => '164¹.4',
            self::FreeIndustrialZone => '164¹.5',
        };
    }

    /** The sub-items of 161.3 that give the base: "გ" or "დ". */
    public function letter(): string
    {
        return mb_substr($this->value, -1);
    }

    public function describe(): string
    {
        return match ($this) {
            self::CustomsWarehouse => 'in a customs warehouse',
            self::FreeIndustrialZone => 'from a free-industrial-zone company',
        };
    }
}
