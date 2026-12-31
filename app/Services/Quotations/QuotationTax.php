<?php

namespace App\Services\Quotations;

use InvalidArgumentException;

final class QuotationTax
{
    public static function rateBasisPoints(string $rate): int
    {
        if (! preg_match('/\A(\d{1,3})(?:\.(\d{1,2}))?\z/', $rate, $parts)) {
            throw new InvalidArgumentException('Select an explicit tax rate with at most two decimal places.');
        }
        $rate = (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
        if ($rate > 10000) {
            throw new InvalidArgumentException('Tax rate must be between zero and 100 percent.');
        }

        return $rate;
    }

    /**
     * @return array<string, mixed>
     */
    public static function line(int $price, int $quantity, ?int $rate, bool $confirmed): array
    {
        if (! $confirmed || $rate === null || $rate < 0 || $rate > 10000) {
            throw new InvalidArgumentException('Explicit tax confirmation is required.');
        }
        $revenue = QuotationPricing::line(0, $price, $quantity)['revenue_scaled'];
        $net = intdiv($revenue + 50, 100);
        // Split before multiplication to avoid overflow at supported price bounds.
        $tax = intdiv($net, 10000) * $rate
            + intdiv(($net % 10000) * $rate + 5000, 10000);

        return ['net_cents' => $net, 'tax_cents' => $tax, 'gross_cents' => $net + $tax];
    }
}
