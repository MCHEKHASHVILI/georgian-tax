<?php

declare(strict_types=1);

namespace GeorgianTax\Excise;

use DateTimeInterface;
use GeorgianTax\Domain\Goods\Commodity;

/**
 * The Art. 188.1 table as configuration, matched by the longest HS prefix. A row whose history is
 * known gives it under 'from' (effective-from date => GEL per unit); on() picks the day's rate, and
 * leaves the row out before its first date, and from a date whose figure is null (a row the law
 * removed). Without on(), a row has the rate it gives itself (today's), unless its history ends in null.
 */
final readonly class ExciseTable
{
    /** @param array<string, array{0: string, 1: float, 2: string, from?: array<string, float|null>}> $rows HS prefix => [unit, GEL per unit, description] */
    public function __construct(private array $rows) {}

    /** The table as it stood on $day: rows without a 'from' history (the database's, already of the day) are kept as they are. */
    public function on(DateTimeInterface $day): self
    {
        $date = $day->format('Y-m-d');
        $rows = [];

        foreach ($this->rows as $prefix => $row) {
            if (!isset($row['from'])) {
                $rows[$prefix] = $row;
                continue;
            }

            $history = $row['from'];
            ksort($history);
            $rate = null;

            foreach ($history as $from => $figure) {
                if ($from <= $date) {
                    $rate = $figure;
                }
            }

            if ($rate !== null) {
                $rows[$prefix] = [$row[0], (float) $rate, $row[2]];
            }
        }

        return new self($rows);
    }

    public static function standard(?string $path = null): self
    {
        return new self(require $path ?? __DIR__ . '/../../resources/law/excise.php');
    }

    /** @return array{unit: string, rate: float, description: string, prefix: string}|null */
    public function find(Commodity $commodity): ?array
    {
        $best = null;

        foreach ($this->rows as $prefix => $row) {
            [$unit, $rate, $description] = $row;
            if (isset($row['from'])) {
                $history = $row['from'];
                ksort($history);
                if (end($history) === null) {
                    continue;
                }
            }

            $digits = preg_replace('/\D/', '', (string) $prefix);

            if ($commodity->startsWith($digits) && strlen($digits) > strlen($best['prefix'] ?? '')) {
                $best = ['unit' => $unit, 'rate' => (float) $rate, 'description' => $description, 'prefix' => $digits];
            }
        }

        return $best;
    }
}
