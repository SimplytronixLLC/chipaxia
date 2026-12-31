<?php

namespace App\Services\Quotations;

use InvalidArgumentException;

final class QuotationPricing
{
    public const SCALE = 10000;

    public const MAX_UNIT = 10000000000;

    public const MAX_QUANTITY = 1000000;

    public static function parseUnit(string $value): int
    {
        if (! preg_match('/\A(\d{1,7})(?:\.(\d{1,4}))?\z/', $value, $parts)) {
            throw new InvalidArgumentException('Enter a non-negative price with at most four decimal places.');
        }
        $scaled = (int) $parts[1] * self::SCALE + (int) str_pad($parts[2] ?? '', 4, '0');
        self::validateUnit($scaled);

        return $scaled;
    }

    private static function validateUnit(int $value): void
    {
        if ($value < 0 || $value > self::MAX_UNIT) {
            throw new InvalidArgumentException('Unit price exceeds supported bounds.');
        }
    }

    public static function sellingPrice(int $cost, int $marginBasisPoints): int
    {
        self::validateUnit($cost);
        if ($cost === 0 || $marginBasisPoints < 0 || $marginBasisPoints > 9500) {
            throw new InvalidArgumentException('Positive cost and margin between 0 and 95 percent required.');
        }
        $denominator = 10000 - $marginBasisPoints;
        $price = intdiv($cost * 10000 + $denominator - 1, $denominator);
        self::validateUnit($price);

        return $price;
    }

    /**
     * @return array<string, mixed>
     */
    public static function line(int $cost, int $price, int $quantity): array
    {
        self::validateUnit($cost);
        self::validateUnit($price);
        if ($quantity < 1 || $quantity > self::MAX_QUANTITY || $price === 0) {
            throw new InvalidArgumentException('Invalid quantity or selling price.');
        }
        $profit = ($price - $cost) * $quantity;

        return [
            'cost_scaled' => $cost * $quantity,
            'revenue_scaled' => $price * $quantity,
            'profit_scaled' => $profit,
            'margin_basis_points' => intdiv(($price - $cost) * 10000, $price),
        ];
    }

    public static function format(int $scaled): string
    {
        $sign = $scaled < 0 ? '-' : '';
        $whole = abs(intdiv($scaled, self::SCALE));
        $fraction = abs($scaled % self::SCALE);

        return $sign.$whole.'.'.str_pad((string) $fraction, 4, '0', STR_PAD_LEFT);
    }
}
