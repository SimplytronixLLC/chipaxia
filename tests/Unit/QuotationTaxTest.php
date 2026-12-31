<?php

namespace Tests\Unit;

use App\Services\Quotations\QuotationTax;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class QuotationTaxTest extends TestCase
{
    public function test_confirmed_zero_tax(): void
    {
        self::assertSame(['net_cents' => 123000, 'tax_cents' => 0, 'gross_cents' => 123000],
            QuotationTax::line(128125, 96, QuotationTax::rateBasisPoints('0'), true));
    }

    public function test_manual_rate(): void
    {
        self::assertSame(['net_cents' => 123000, 'tax_cents' => 22140, 'gross_cents' => 145140],
            QuotationTax::line(128125, 96, QuotationTax::rateBasisPoints('18'), true));
    }

    public function test_unconfirmed_zero_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        QuotationTax::line(128125, 96, 0, false);
    }

    public function test_missing_rate_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        QuotationTax::line(128125, 96, null, true);
    }

    public function test_rounding(): void
    {
        self::assertSame(['net_cents' => 5, 'tax_cents' => 1, 'gross_cents' => 6],
            QuotationTax::line(500, 1, 1000, true));
    }
}
