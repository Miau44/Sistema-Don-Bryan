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

    public static function toWholeBolivianoCents(string|int $amount): int
    {
        $value = (string) $amount;
        if (! preg_match('/^(\d{1,16})(?:\.0{1,2})?$/', $value, $parts)) {
            throw new InvalidArgumentException('El importe debe ser un número entero de bolivianos.');
        }

        $whole = (int) $parts[1];
        if ($whole > intdiv(self::MAX_CENTS, 100)) {
            throw new InvalidArgumentException('El importe supera el límite permitido.');
        }

        return $whole * 100;
    }

    public static function roundCentsToWholeBoliviano(int $cents): int
    {
        $negative = $cents < 0;
        $absolute = abs($cents);
        $rounded = intdiv($absolute + 50, 100) * 100;

        return $negative ? -$rounded : $rounded;
    }

    public static function fromCents(int $cents): string
    {
        $negative = $cents < 0;
        $absolute = abs($cents);

        return ($negative ? '-' : '').intdiv($absolute, 100).'.'.str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function localized(string $amount): string
    {
        $cents = self::signedCents($amount);

        if ($cents % 100 !== 0) {
            return self::localizedCents($amount);
        }

        return self::localizedInteger((string) intdiv(self::roundCentsToWholeBoliviano($cents), 100));
    }

    public static function localizedCents(string $amount): string
    {
        $cents = self::signedCents($amount);
        $negative = $cents < 0;
        $absolute = abs($cents);
        $whole = self::localizedInteger((string) intdiv($absolute, 100));

        return ($negative ? '-' : '').$whole.','.str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function localizedInteger(string|int $value): string
    {
        $negative = str_starts_with((string) $value, '-');
        $absolute = $negative ? substr((string) $value, 1) : (string) $value;
        $whole = preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $absolute);

        return ($negative ? '-' : '').$whole;
    }

    public static function signedCents(string $amount): int
    {
        return str_starts_with($amount, '-')
            ? -self::toCents(substr($amount, 1))
            : self::toCents($amount);
    }

    public static function multiplyDecimalsToCents(string $left, string $right, int $scale = 6): int
    {
        $leftDigits = self::scaledDigits($left, $scale);
        $rightDigits = self::scaledDigits($right, $scale);
        $product = self::multiplyDigits($leftDigits, $rightDigits);
        $fractionDigits = $scale * 2;
        $whole = substr($product, 0, -$fractionDigits) ?: '0';
        $fraction = str_pad(substr($product, -$fractionDigits), $fractionDigits, '0', STR_PAD_LEFT);
        $cents = ltrim($whole.$fraction[0].($fraction[1] ?? '0'), '0') ?: '0';
        if (strlen($fraction) > 2 && (int) $fraction[2] >= 5) {
            $cents = self::addDigits($cents, '1');
        }
        if (strlen($cents) > 18 || (strlen($cents) === 18 && strcmp($cents, (string) self::MAX_CENTS) > 0)) {
            throw new InvalidArgumentException('El subtotal supera el límite de dinero permitido.');
        }

        return (int) $cents;
    }

    public static function cleanDecimal(string $value, int $minimumFractionDigits = 0): string
    {
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        $fraction = rtrim($fraction, '0');
        if (strlen($fraction) < $minimumFractionDigits) {
            $fraction = str_pad($fraction, $minimumFractionDigits, '0');
        }

        return $whole.($fraction === '' ? '' : '.'.$fraction);
    }

    public static function localizedDecimal(string $value, int $minimumFractionDigits = 0, int $maximumFractionDigits = 6): string
    {
        $negative = str_starts_with($value, '-');
        $absolute = $negative ? substr($value, 1) : $value;
        [$whole, $fraction] = array_pad(explode('.', $absolute, 2), 2, '');
        $fraction = rtrim(substr($fraction, 0, $maximumFractionDigits), '0');
        if (strlen($fraction) < $minimumFractionDigits) {
            $fraction = str_pad($fraction, $minimumFractionDigits, '0');
        }
        $whole = preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $whole);

        return ($negative ? '-' : '').$whole.($fraction === '' ? '' : ','.$fraction);
    }

    public static function localizedRoundedDecimal(string $value, int $fractionDigits): string
    {
        $fraction = explode('.', $value, 2)[1] ?? '';
        $scaled = self::scaledDigits($value, $fractionDigits);
        $roundDigit = (int) ($fraction[$fractionDigits] ?? '0');
        $remaining = substr($fraction, $fractionDigits + 1);
        $lastDigit = (int) substr($scaled, -1);
        if ($roundDigit > 5 || ($roundDigit === 5 && (trim($remaining, '0') !== '' || $lastDigit % 2 === 1))) {
            $scaled = self::addDigits($scaled, '1');
        }
        $scaled = str_pad($scaled, $fractionDigits + 1, '0', STR_PAD_LEFT);
        $rounded = $fractionDigits === 0 ? $scaled : substr($scaled, 0, -$fractionDigits).'.'.substr($scaled, -$fractionDigits);

        return self::localizedDecimal($rounded, $fractionDigits, $fractionDigits);
    }

    public static function addDecimals(string $left, string $right, int $scale = 6): string
    {
        $digits = self::addDigits(self::scaledDigits($left, $scale), self::scaledDigits($right, $scale));
        $digits = str_pad($digits, $scale + 1, '0', STR_PAD_LEFT);

        return substr($digits, 0, -$scale).'.'.substr($digits, -$scale);
    }

    private static function scaledDigits(string $value, int $scale): string
    {
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');

        return ltrim($whole.str_pad(substr($fraction, 0, $scale), $scale, '0'), '0') ?: '0';
    }

    private static function multiplyDigits(string $left, string $right): string
    {
        $result = array_fill(0, strlen($left) + strlen($right), 0);
        for ($i = strlen($left) - 1; $i >= 0; $i--) {
            for ($j = strlen($right) - 1; $j >= 0; $j--) {
                $position = $i + $j + 1;
                $sum = ((int) $left[$i] * (int) $right[$j]) + $result[$position];
                $result[$position] = $sum % 10;
                $result[$position - 1] += intdiv($sum, 10);
            }
        }

        return ltrim(implode('', $result), '0') ?: '0';
    }

    private static function addDigits(string $left, string $right): string
    {
        $left = strrev($left);
        $right = strrev($right);
        $carry = 0;
        $result = '';
        for ($i = 0, $length = max(strlen($left), strlen($right)); $i < $length; $i++) {
            $sum = (int) ($left[$i] ?? 0) + (int) ($right[$i] ?? 0) + $carry;
            $result .= (string) ($sum % 10);
            $carry = intdiv($sum, 10);
        }
        if ($carry) {
            $result .= (string) $carry;
        }

        return strrev($result);
    }
}
