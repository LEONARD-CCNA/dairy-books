<?php
declare(strict_types=1);

namespace DairyBooks;

final class Dates
{
    public static function check(string $date): string
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$d || $d->format('Y-m-d') !== $date) {
            throw new Problem("\"$date\" is not a date. Use year-month-day, like 2026-03-31.");
        }
        return $date;
    }

    public static function addDays(string $date, int $days): string
    {
        return (new \DateTimeImmutable(self::check($date)))->modify("$days days")->format('Y-m-d');
    }

    /** Whole days from $a to $b. */
    public static function between(string $a, string $b): int
    {
        return (int) (new \DateTimeImmutable($a))->diff(new \DateTimeImmutable($b))->format('%r%a');
    }
}
