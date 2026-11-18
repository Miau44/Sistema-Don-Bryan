<?php

namespace App\Services;

use InvalidArgumentException;

final class MoneyAmount
{
    public const MAX_CENTS = 999_999_999_999_999_999;

    public static function toCents(string|int $amount): int
    {
        $value = (string) $amount;
        if (! preg_match('/^(\d{1,16})(?:\.(\d{1,2}))?$/', $value, $parts)) {
            throw new InvalidArgumentException('El importe debe tener hasta 16 dígitos enteros y 2 decimales.');
        }

        $whole = (int) $parts[1];
        $fraction = (int) str_pad($parts[2] ?? '', 2, '0');
        $cents = $whole * 100 + $fraction;

        if ($cents > self::MAX_CENTS) {
            throw new InvalidArgumentException('El importe supera el límite permitido.');
        }

        return $cents;
    }

    public static function fromCents(int $cents): string
    {
        $negative = $cents < 0;
        $absolute = abs($cents);

        return ($negative ? '-' : '').intdiv($absolute, 100).'.'.str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function localized(string $amount): string
    {
        $negative = str_starts_with($amount, '-');
        $absolute = $negative ? substr($amount, 1) : $amount;
        [$whole, $fraction] = array_pad(explode('.', $absolute, 2), 2, '00');
        $whole = preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $whole);

        return ($negative ? '-' : '').$whole.','.$fraction;
    }

    public static function signedCents(string $amount): int
    {
        return str_starts_with($amount, '-')
            ? -self::toCents(substr($amount, 1))
            : self::toCents($amount);
    }
}
