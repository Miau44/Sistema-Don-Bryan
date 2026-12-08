<?php

namespace Tests\Unit;

use App\Services\GoldPricingCalculator;
use App\Services\MoneyAmount;
use PHPUnit\Framework\TestCase;

class GoldPricingCalculatorTest extends TestCase
{
    public function test_reference_laws_match_gold_trading_formula_and_half_even_display(): void
    {
        $calculator = new GoldPricingCalculator;
        $expected = [
            '99' => '837,84',
            '98' => '829,38',
            '97' => '820,91',
            '90' => '761,67',
            '80' => '677,04',
            '50' => '423,15',
        ];

        foreach ($expected as $purity => $displayedPrice) {
            $result = $calculator->calculate('3782.04', '6.96', '0', $purity, '10');
            self::assertSame($displayedPrice, MoneyAmount::localizedRoundedDecimal($result['price_per_gram'], 2));
        }
    }

    public function test_subtotal_uses_full_unit_price_precision_before_rounding_to_cents(): void
    {
        $result = (new GoldPricingCalculator)->calculate('3782.04', '6.96', '0', '97', '10');

        self::assertSame('8209.14', MoneyAmount::fromCents($result['subtotal_cents']));
        self::assertSame('820.914317', MoneyAmount::cleanDecimal($result['price_per_gram'], 0));
    }

    public function test_discount_and_law_ranges_are_validated(): void
    {
        $calculator = new GoldPricingCalculator;

        $this->expectException(\InvalidArgumentException::class);
        $calculator->calculate('3782.04', '6.96', '100.01', '97', '10');
    }

    public function test_discount_and_weight_changes_recalculate_subtotals_with_the_same_precision(): void
    {
        $calculator = new GoldPricingCalculator;

        $discounted = $calculator->calculate('3782.04', '6.96', '2', '97', '10');
        $heavier = $calculator->calculate('3782.04', '6.96', '0', '97', '11');

        self::assertSame('804,50', MoneyAmount::localizedRoundedDecimal($discounted['price_per_gram'], 2));
        self::assertSame('8044.96', MoneyAmount::fromCents($discounted['subtotal_cents']));
        self::assertSame('9030.06', MoneyAmount::fromCents($heavier['subtotal_cents']));
    }

    public function test_display_rounding_uses_half_even_at_exact_ties(): void
    {
        self::assertSame('1,22', MoneyAmount::localizedRoundedDecimal('1.225000', 2));
        self::assertSame('1,24', MoneyAmount::localizedRoundedDecimal('1.235000', 2));
    }
}
