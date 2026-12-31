<?php

namespace Tests\Unit;

use App\Services\Quotations\QuotationPricing as Pricing;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class QuotationPricingTest extends TestCase
{
    public function test_exact_decimal_and_margin(): void
    {
        $cost = Pricing::parseUnit('0.25');
        $price = Pricing::sellingPrice($cost, 2000);
        self::assertSame(3125, $price);
        self::assertSame(['cost_scaled' => 240000, 'revenue_scaled' => 300000, 'profit_scaled' => 60000, 'margin_basis_points' => 2000], Pricing::line($cost, $price, 96));
        self::assertSame('30.0000', Pricing::format(300000));
    }

    public function test_rounds_up_to_preserve_target_margin(): void
    {
        self::assertSame(2, Pricing::sellingPrice(1, 2000));
    }

    public function test_negative_profit_is_visible(): void
    {
        self::assertSame(-5000, Pricing::line(10000, 5000, 1)['profit_scaled']);
        self::assertSame('-0.5000', Pricing::format(-5000));
    }

    public function test_rejects_excess_precision(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Pricing::parseUnit('0.00001');
    }

    public function test_rejects_invalid_margin(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Pricing::sellingPrice(10000, 10000);
    }

    public function test_rejects_invalid_quantity(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Pricing::line(10000, 12000, 0);
    }
}
