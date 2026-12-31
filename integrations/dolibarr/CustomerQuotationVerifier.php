<?php

final class CustomerQuotationVerifier
{
    private static function decimal($value, int $places): string
    {
        if (! is_numeric($value) || ! is_finite((float) $value)) {
            throw new RuntimeException('Invalid persisted decimal');
        }

        return number_format((float) $value, $places, '.', '');
    }

    public static function verify(array $expected, array $saved, int $id): array
    {
        foreach (['quote_uuid', 'rfq_reference', 'currency', 'customer_id', 'contact_id', 'valid_until'] as $field) {
            if (! array_key_exists($field, $saved) || ! array_key_exists($field, $expected)
                || $saved[$field] !== $expected[$field]) {
                throw new RuntimeException('Quotation identity mismatch: '.$field);
            }
        }
        if (($saved['proposal_id'] ?? null) !== $id
            || ($saved['proposal_status'] ?? null) !== 0
            || empty($saved['proposal_reference'])
            || ! isset($saved['lines']) || ! is_array($saved['lines'])
            || count($saved['lines']) !== count($expected['lines'])) {
            throw new RuntimeException('Quotation header or line count mismatch');
        }
        $ids = [];
        foreach (array_values($expected['lines']) as $index => $line) {
            $actual = $saved['lines'][$index];
            $lineId = $actual['line_id'] ?? null;
            if (! is_int($lineId) || $lineId < 1 || isset($ids[$lineId])) {
                throw new RuntimeException('Invalid quotation line identifier');
            }
            $ids[$lineId] = true;
            foreach (['part_number', 'manufacturer', 'date_code', 'lead_time', 'part_condition', 'quantity'] as $field) {
                if (! array_key_exists($field, $actual) || $actual[$field] !== $line[$field]) {
                    throw new RuntimeException('Quotation line mismatch: '.$field);
                }
            }
            if (array_key_exists('packaging', $line) && ($actual['packaging'] ?? null) !== $line['packaging']) {
                throw new RuntimeException('Quotation line mismatch: packaging');
            }
            foreach (['unit_price' => 4, 'unit_cost' => 4, 'tax_rate' => 2, 'net' => 2, 'tax' => 2, 'gross' => 2] as $field => $places) {
                if (self::decimal($actual[$field] ?? null, $places) !== self::decimal($line[$field] ?? null, $places)) {
                    throw new RuntimeException('Quotation monetary mismatch: '.$field);
                }
            }
        }
        foreach (['net', 'tax', 'gross'] as $field) {
            if (self::decimal($saved[$field] ?? null, 2) !== self::decimal($expected[$field] ?? null, 2)) {
                throw new RuntimeException('Quotation total mismatch: '.$field);
            }
        }
        if (($saved['public_terms'] ?? null) !== ($expected['public_terms'] ?? null)) {
            throw new RuntimeException('Quotation terms mismatch');
        }

        return $saved;
    }
}
