<?php

namespace App\Services;

use Brick\Math\BigInteger;
use InvalidArgumentException;

/** Gold purchase valuation using the manually supplied troy-ounce quote. */
final class GoldPricingCalculator
{
    public const GRAMS_PER_TROY_OUNCE = '31.1035';

    private const SCALE = 1_000_000;
    private const SCALE_TEXT = '1000000';
    private const PRICE_DENOMINATOR = '311035000000000000000000000000';

    /**
     * Calculate with exact integer ratios. The returned unit price is stored at six decimal places,
     * while the item subtotal is rounded directly from the unrounded formula to cents (half even).
     *
     * @return array{price_per_gram: string, subtotal_cents: int}
     */
    public function calculate(string $ounceUsd, string $exchangeRate, string $discount, string $purity, string $weight): array
    {
        $ounce = $this->scaled($ounceUsd, 'Precio de onza');
        $rate = $this->scaled($exchangeRate, 'Tipo de cambio');
        $discountValue = $this->scaled($discount, 'Descuento');
        $purityValue = $this->scaled($purity, 'Ley');
        $weightValue = $this->scaled($weight, 'Peso');

        $zero = BigInteger::of(0);
        $scale = BigInteger::of(self::SCALE_TEXT);
        $hundred = BigInteger::of(100);

        if ($ounce->compareTo($zero) <= 0) {
            throw new InvalidArgumentException('La cotización de la onza debe ser mayor que cero.');
        }
        if ($rate->compareTo($zero) <= 0) {
            throw new InvalidArgumentException('El tipo de cambio debe ser mayor que cero.');
        }
        if ($discountValue->compareTo($zero) < 0 || $discountValue->compareTo($hundred->multipliedBy($scale)) > 0) {
            throw new InvalidArgumentException('El descuento debe estar entre 0 y 100 %.');
        }
        if ($purityValue->compareTo(BigInteger::of(50)->multipliedBy($scale)) < 0
            || $purityValue->compareTo(BigInteger::of(99_990_000)) > 0) {
            throw new InvalidArgumentException('La ley debe estar entre 50 y 99,99 %.');
        }
        if ($weightValue->compareTo($zero) <= 0) {
            throw new InvalidArgumentException('El peso debe ser mayor que cero.');
        }

        // price = ounce × exchange × purity × discount factor / (10^24 × 311035)
        // All inputs are represented as six-place integers and 31.1035 = 311035 / 10000.
        $discountFactor = $hundred->multipliedBy($scale)->minus($discountValue);
        $unitNumerator = $ounce->multipliedBy($rate)->multipliedBy($purityValue)->multipliedBy($discountFactor);
        $unitDenominator = BigInteger::of(self::PRICE_DENOMINATOR);

        $unitScaled = $this->divideHalfEven($unitNumerator->multipliedBy($scale), $unitDenominator);
        if ($unitScaled->compareTo($zero) <= 0 || strlen($unitScaled->toBase(10)) > 18) {
            throw new InvalidArgumentException('El precio calculado por gramo no es válido.');
        }

        // cents = exact unit price × weight × 100; round only once at the subtotal boundary.
        $subtotalNumerator = $unitNumerator->multipliedBy($weightValue)->multipliedBy(100);
        $subtotalDenominator = $unitDenominator->multipliedBy($scale);
        $subtotalCents = $this->divideHalfEven($subtotalNumerator, $subtotalDenominator);
        if ($subtotalCents->compareTo(BigInteger::of(MoneyAmount::MAX_CENTS)) > 0) {
            throw new InvalidArgumentException('El subtotal supera el límite de dinero permitido.');
        }

        return [
            'price_per_gram' => $this->decimalFromScaledInteger($unitScaled->toBase(10), 6),
            'subtotal_cents' => $subtotalCents->toInt(),
        ];
    }

    private function scaled(string $value, string $label): BigInteger
    {
        if (! preg_match('/^(\d{1,12})(?:\.(\d{1,6}))?$/', $value, $parts)) {
            throw new InvalidArgumentException($label.' debe ser un número decimal válido con hasta 6 decimales.');
        }

        return BigInteger::of(($parts[1] ?: '0').str_pad($parts[2] ?? '', 6, '0'));
    }

    private function divideHalfEven(BigInteger $numerator, BigInteger $denominator): BigInteger
    {
        $quotient = $numerator->quotient($denominator);
        $remainder = $numerator->remainder($denominator);
        $comparison = $remainder->multipliedBy(2)->compareTo($denominator);

        return $comparison > 0 || ($comparison === 0 && ! $quotient->isEven())
            ? $quotient->plus(1)
            : $quotient;
    }

    private function decimalFromScaledInteger(string $digits, int $scale): string
    {
        $digits = str_pad($digits, $scale + 1, '0', STR_PAD_LEFT);

        return substr($digits, 0, -$scale).'.'.substr($digits, -$scale);
    }
}
