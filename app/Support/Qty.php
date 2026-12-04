<?php

namespace App\Support;

use InvalidArgumentException;

/** Quantities are stored as integer thousandths of the base unit (2.5 m = 2500). */
final class Qty
{
    public const ONE = 1000;

    public static function fromInput(string $decimal): int
    {
        $clean = str_replace(',', '', trim($decimal));
        if (! preg_match('/^(\d+)(?:\.(\d{1,3}))?$/', $clean, $m)) {
            throw new InvalidArgumentException('Enter a quantity like 2 or 2.5 (up to 3 decimals).');
        }
        if (strlen($m[1]) > 5) { // max 99,999.999: price x quantity stays inside a 64-bit integer
            throw new InvalidArgumentException('That quantity is too big.');
        }

        return (int) $m[1] * self::ONE + (int) str_pad($m[2] ?? '0', 3, '0');
    }

    public static function format(int $milli): string
    {
        $sign = $milli < 0 ? '-' : '';
        $abs = abs($milli);
        $whole = number_format(intdiv($abs, self::ONE));
        $frac = rtrim(str_pad((string) ($abs % self::ONE), 3, '0', STR_PAD_LEFT), '0');

        return $sign.$whole.($frac === '' ? '' : '.'.$frac);
    }
}
