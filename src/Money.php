<?php
declare(strict_types=1);

namespace DairyBooks;

/**
 * Money is always a whole number of the currency's smallest unit, never a float. The books are kept in
 * Kenya shillings (cents), and every foreign amount also carries its value in them.
 */
final class Money
{
    public const BASE = 'KES';

    /** Decimal places in use for each currency. */
    public const PLACES = ['KES' => 2, 'UGX' => 0, 'TZS' => 2, 'RWF' => 0, 'BIF' => 0, 'USD' => 2];

    public const RATE_SCALE = 1_000_000;

    public function __construct(private readonly Database $db)
    {
    }

    public static function places(string $currency): int
    {
        return self::PLACES[$currency] ?? throw new Problem("Unknown currency $currency.");
    }

    /** "1,250.50" in KES becomes 125050. */
    public static function parse(string $text, string $currency): int
    {
        return self::fixed($text, self::places($currency), "$currency amount");
    }

    public static function format(int $minor, string $currency = self::BASE): string
    {
        $places = self::places($currency);
        $digits = str_pad((string) abs($minor), $places + 1, '0', STR_PAD_LEFT);
        $whole = $places ? substr($digits, 0, -$places) : $digits;
        $whole = strrev(implode(',', str_split(strrev($whole), 3)));
        return ($minor < 0 ? '-' : '') . $whole . ($places ? '.' . substr($digits, -$places) : '');
    }

    /** Reads a plain decimal with at most $places decimals into a whole number, without going through a float. */
    public static function fixed(string $text, int $places, string $what): int
    {
        $text = str_replace([',', ' '], '', trim($text));
        if (!preg_match('/^(\d{1,12})(?:\.(\d+))?$/', $text, $m) || strlen(rtrim($m[2] ?? '', '0')) > $places) {
            throw new Problem("\"$text\" is not a valid $what.");
        }
        return (int) ($m[1] . str_pad(substr($m[2] ?? '', 0, $places), $places, '0'));
    }

    /** $a × $b ÷ $c, rounded half away from zero, refusing to overflow. */
    public static function mulDiv(int $a, int $b, int $c): int
    {
        $product = $a * $b;
        if (!is_int($product)) {
            throw new Problem('That amount is too large.');
        }
        $half = intdiv($c, 2);
        return intdiv($product < 0 ? $product - $half : $product + $half, $c);
    }

    public function setRate(string $currency, string $date, string $kesPerUnit): void
    {
        self::places($currency);
        $rate = self::fixed($kesPerUnit, 6, 'exchange rate');
        if ($currency === self::BASE || $rate === 0) {
            throw new Problem('Give a rate above zero for a foreign currency.');
        }
        $this->db->run('INSERT INTO exchange_rates VALUES (?,?,?) ON CONFLICT DO UPDATE SET rate = excluded.rate', [$currency, Dates::check($date), $rate]);
    }

    /** The latest rate on or before $date. */
    public function rate(string $currency, string $date): int
    {
        if ($currency === self::BASE) {
            return self::RATE_SCALE;
        }
        $rate = $this->db->value('SELECT rate FROM exchange_rates WHERE currency = ? AND date <= ? ORDER BY date DESC LIMIT 1', [$currency, $date]);
        return $rate !== null ? (int) $rate : throw new Problem("There is no $currency exchange rate on or before $date.");
    }

    public function toBase(int $minor, string $currency, string $date): int
    {
        $scale = 10 ** (self::places(self::BASE) - self::places($currency));
        return self::mulDiv($minor * $scale, $this->rate($currency, $date), self::RATE_SCALE);
    }
}
