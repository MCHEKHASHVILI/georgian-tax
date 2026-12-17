<?php

declare(strict_types=1);

namespace GeorgianTax\Excise;

use DateTimeInterface;

/**
 * The figures the excise rate rules apply — cars (188.9–17), motorcycles by age (188.1), tobacco
 * (188.1, 188.1¹), alcoholic drinks (188¹.1), call termination (188.3) — as they stood on the day.
 * From resources/law/excise_rules.php, or the database through LawTables. A row missing on the day
 * (repealed, or not yet in force) is null, and the rule says so instead of guessing a figure.
 * The file gives a row's known history under 'from' (date => figures); on() picks the day's.
 */
final readonly class ExciseRules
{
    public const CARS = 'excise.188.cars';
    public const MOTORCYCLES = 'excise.188.1.motorcycles';
    public const TOBACCO = 'excise.188.1.tobacco';
    public const ALCOHOL = 'excise.188¹.1';
    public const CALLS = 'excise.188.3';

    public const TABLES = [self::CARS, self::MOTORCYCLES, self::TOBACCO, self::ALCOHOL, self::CALLS];

    /** @param array<string, array<string, array<string, mixed>>> $tables table => key => values (unit, rate, percent, description) */
    public function __construct(private array $tables) {}

    public static function standard(?string $path = null): self
    {
        return new self(require $path ?? __DIR__ . '/../../resources/law/excise_rules.php');
    }

    /**
     * The tables as they stood on $day: a row with a 'from' history takes the figures of its latest
     * date on or before the day, and is left out before its first. Rows without one (the database's,
     * already of the day) are kept as they are.
     */
    public function on(DateTimeInterface $day): self
    {
        $date = $day->format('Y-m-d');
        $tables = [];

        foreach ($this->tables as $table => $rows) {
            foreach ($rows as $key => $row) {
                if (!isset($row['from'])) {
                    $tables[$table][$key] = $row;
                    continue;
                }

                $history = $row['from'];
                ksort($history);
                $inForce = null;

                foreach ($history as $from => $figures) {
                    if ($from <= $date) {
                        $inForce = $figures;
                    }
                }

                unset($row['from']);
                if ($inForce !== null) {
                    $tables[$table][$key] = [...$row, ...$inForce];
                }
            }

            $tables[$table] ??= [];
        }

        return new self($tables);
    }

    /** The row's rate: GEL per unit, or the multiplier or reduction a '×' or '%' row sets. */
    public function rate(string $table, string $key): ?float
    {
        $rate = $this->tables[$table][$key]['rate'] ?? null;

        return $rate === null ? null : (float) $rate;
    }

    /** The row's share of the retail price, in percent (tobacco, 188.1¹). */
    public function percent(string $table, string $key): ?float
    {
        $percent = $this->tables[$table][$key]['percent'] ?? null;

        return $percent === null ? null : (float) $percent;
    }
}
