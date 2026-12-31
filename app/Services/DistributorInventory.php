<?php

namespace App\Services;

use App\Models\Part;
use Illuminate\Support\Facades\DB;

class DistributorInventory
{
    private function integer(mixed $value): ?int
    {
        if (is_string($value)) {
            $value = str_replace(',', '', trim($value));
        }
        $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);

        return $number === false ? null : $number;
    }

    /**
     * @param array<string, mixed> $row
     */
    public function capture(Part $part, array $row): void
    {
        $mouser = ($row['_source'] ?? '') === 'Mouser';
        $provider = $mouser ? 'mouser' : 'digikey';
        if (! config($mouser ? 'harvest.mouser_show_on_site' : 'harvest.digikey.show_on_site')) {
            return;
        }
        $availability = $mouser ? ($row['_availability'] ?? null) : null;
        $quantity = $mouser ? null : $this->integer($row['QuantityAvailable'] ?? null);
        if ($mouser && is_string($availability) && preg_match('/^([0-9,]+)\\s+In Stock$/i', trim($availability), $match)) {
            $quantity = $this->integer($match[1]);
        }
        $moq = $mouser ? $this->integer($row['_moq'] ?? null) : null;
        $breaks = [];
        if ($mouser) {
            foreach ($row['_price_breaks'] ?? [] as $price) {
                $qty = $this->integer($price['Quantity'] ?? null);
                $currency = $price['Currency'] ?? null;
                $amount = $price['Price'] ?? null;
                if ($qty > 0 && is_string($currency) && preg_match('/^[A-Z]{3}$/', $currency) && is_scalar($amount)) {
                    $breaks[] = ['quantity' => $qty, 'price' => (string) $amount, 'currency' => $currency];
                }
            }
        }
        DB::table('distributor_inventory')->upsert([[
            'part_id' => $part->id, 'provider' => $provider, 'quantity' => $quantity, 'moq' => $moq,
            'price_breaks' => $breaks ? json_encode($breaks, JSON_THROW_ON_ERROR) : null,
            'availability_text' => is_string($availability) ? mb_substr($availability, 0, 255) : null,
            'checked_at' => now(),
        ]], ['part_id', 'provider'], ['quantity', 'moq', 'price_breaks', 'availability_text', 'checked_at']);
    }
}
