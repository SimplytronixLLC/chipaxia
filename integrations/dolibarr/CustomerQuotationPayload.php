<?php

final class CustomerQuotationPayload
{
    private static function decimal($value, int $places): int
    {
        if (! is_string($value) || ! preg_match('/^\d{1,7}(?:\.\d{1,'.$places.'})?$/D', $value)) {
            throw new InvalidArgumentException('Invalid quotation decimal');
        }
        $parts = explode('.', $value, 2);

        return (int) $parts[0] * (10 ** $places) + (int) str_pad($parts[1] ?? '', $places, '0');
    }

    private static function money(int $cents): string
    {
        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function validate(array $d): array
    {
        if (($d['currency'] ?? null) !== 'USD'
            || ! is_string($d['quote_uuid'] ?? null)
            || ! preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D', $d['quote_uuid'])) {
            throw new InvalidArgumentException('Invalid quotation identity or currency');
        }
        foreach (['customer_id', 'contact_id'] as $field) {
            if (! is_int($d[$field] ?? null) || $d[$field] < 1) {
                throw new InvalidArgumentException('Invalid customer identity');
            }
        }
        foreach (['rfq_reference' => 50, 'public_terms' => 4000] as $field => $max) {
            if (! is_string($d[$field] ?? null) || dol_strlen($d[$field]) > $max
                || ($field === 'rfq_reference' && trim($d[$field]) === '')) {
                throw new InvalidArgumentException('Invalid '.$field);
            }
        }
        $today = new DateTimeImmutable(date('Y-m-d'));
        $until = DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($d['valid_until'] ?? ''));
        if (! $until || $until->format('Y-m-d') !== $d['valid_until'] || $until < $today || $until > $today->modify('+365 days')) {
            throw new InvalidArgumentException('Invalid quotation validity');
        }
        $d['date_timestamp'] = $today->getTimestamp();
        $d['validity_days'] = (int) $today->diff($until)->days;
        if (! is_array($d['lines'] ?? null) || ! array_is_list($d['lines']) || count($d['lines']) < 1 || count($d['lines']) > 100) {
            throw new InvalidArgumentException('Invalid quotation lines');
        }
        $net = $tax = 0;
        foreach ($d['lines'] as &$line) {
            if (! is_array($line)) {
                throw new InvalidArgumentException('Invalid quotation line');
            }
            foreach (['part_number' => 150, 'manufacturer' => 150, 'date_code' => 80, 'lead_time' => 100, 'part_condition' => 100] as $field => $max) {
                if (! is_string($line[$field] ?? null) || trim($line[$field]) === '' || dol_strlen($line[$field]) > $max) {
                    throw new InvalidArgumentException('Invalid line '.$field);
                }
            }
            if (isset($line['packaging']) && (! is_string($line['packaging']) || dol_strlen($line['packaging']) > 100)) {
                throw new InvalidArgumentException('Invalid line packaging');
            }
            $qty = $line['quantity'] ?? null;
            $price = self::decimal($line['unit_price'] ?? null, 4);
            $cost = self::decimal($line['unit_cost'] ?? null, 4);
            $rate = self::decimal($line['tax_rate'] ?? null, 2);
            if (! is_int($qty) || $qty < 1 || $qty > 1000000 || $price < 1 || $price > 10000000000 || $cost > 10000000000 || $rate > 10000) {
                throw new InvalidArgumentException('Invalid quantity, price or tax rate');
            }
            $n = intdiv($price * $qty + 50, 100);
            $t = intdiv($n, 10000) * $rate + intdiv(($n % 10000) * $rate + 5000, 10000);
            $line['net'] = self::money($n);
            $line['tax'] = self::money($t);
            $line['gross'] = self::money($n + $t);
            $net += $n;
            $tax += $t;
        }
        unset($line);
        $d['net'] = self::money($net);
        $d['tax'] = self::money($tax);
        $d['gross'] = self::money($net + $tax);

        return $d;
    }
}
