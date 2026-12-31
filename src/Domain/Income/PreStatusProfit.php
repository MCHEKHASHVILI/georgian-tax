<?php

declare(strict_types=1);

namespace GeorgianTax\Domain\Income;

use GeorgianTax\Domain\Event\Pay;
use GeorgianTax\Domain\Party\Status;

/**
 * Art. 309.148 (Law №1975-VIმს-XIმპ) — whether a dividend of a company holding a status is paid out of the
 * net profit received in a reporting period before the status was granted.
 *
 * The dividend's profit is `Pay::$profitYear` (and `$profitMonth`, when given); the day the status was
 * granted is `Party::$statusSince`. A company taxed on what it pays out reports by the calendar month
 * (135.2), so the month is the period compared; given only the year, the year is. The period in which the
 * status was granted is neither before nor after it, unless the status was granted on its first day: the
 * Code does not say how its profit is split.
 */
enum PreStatusProfit
{
    /** Profit of a period before the one the status was granted in: the general rules (309.148). */
    case Before;

    /** Profit of a period from the status on. */
    case After;

    /** Profit of the period the status was granted in, after its first day. */
    case GrantPeriod;

    /** The dividend's profit year or the day of the status is not given. */
    case NotGiven;

    public static function of(Pay $pay, Status ...$statuses): self
    {
        $since = null;

        foreach ($statuses as $status) {
            $since ??= $pay->payer->since($status);
        }

        if ($since === null || $pay->profitYear === null) {
            return self::NotGiven;
        }

        [$year, $month, $day] = array_map('intval', explode('-', $since->format('Y-n-j')));

        $profit = $pay->profitMonth === null ? [$pay->profitYear] : [$pay->profitYear, $pay->profitMonth];
        $granted = $pay->profitMonth === null ? [$year] : [$year, $month];
        $firstDay = $pay->profitMonth === null ? $month === 1 && $day === 1 : $day === 1;

        return match ($profit <=> $granted) {
            -1 => self::Before,
            1 => self::After,
            default => $firstDay ? self::After : self::GrantPeriod,
        };
    }

    /** The period, for notes: "2027" or "March 2027". */
    public static function period(Pay $pay): string
    {
        return $pay->profitMonth === null
            ? (string) $pay->profitYear
            : (new \DateTimeImmutable(sprintf('%d-%02d-01', $pay->profitYear, $pay->profitMonth)))->format('F Y');
    }
}
