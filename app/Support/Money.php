<?php

namespace App\Support;

use InvalidArgumentException;

/** Money is stored as integer centavos. */
final class Money
{
    public static function format(int $centavos): string
    {
        $sign = $centavos < 0 ? '-' : '';

        return $sign.'₱'.number_format(abs($centavos) / 100, 2);
    }

    public static function fromInput(string $pesos): int
    {
        $clean = str_replace(',', '', trim($pesos));
        if (! preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', $clean, $m)) {
            throw new InvalidArgumentException("Enter an amount like 265 or 3,773.30.");
        }
        if (strlen($m[1]) > 8) { // max 99,999,999.99: keeps every money calculation inside a 64-bit integer
            throw new InvalidArgumentException('That amount is too big.');
        }

        return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '0', 2, '0');
    }
}
