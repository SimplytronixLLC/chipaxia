<?php

namespace App\Services\Erp;

use Illuminate\Support\Facades\DB;
use RuntimeException;

class SupplierOfferSyncService
{
    public function __construct(private DolibarrClient $client) {}

    public function sync(int $id): object
    {
        $offer = DB::table('supplier_offer_records')->where('id', $id)->first();
        if (! $offer) {
            throw new RuntimeException('Supplier offer not found.');
        }
        $mapping = DB::table('erp_supplier_mappings')
            ->where('supplier_reference', $offer->supplier_reference)
            ->where('active', true)->first();
        $rfq = DB::table('sourcing_requests')->where('id', $offer->sourcing_request_id)->first();
        if (! $mapping || ! $rfq || $offer->currency !== 'USD') {
            throw new RuntimeException('Missing active supplier mapping or invalid RFQ/currency.');
        }

        $scaled = (int) $offer->unit_cost_scaled;
        $payload = [
            'offer_uuid' => $offer->external_key,
            'rfq_reference' => $rfq->reference,
            'supplier_id' => (int) $mapping->erp_supplier_id,
            'supplier_code' => $mapping->erp_supplier_code,
            'supplier_quote_reference' => (string) $offer->supplier_quote_reference,
            'part_number' => $offer->part_number,
            'manufacturer' => $offer->manufacturer,
            'quantity' => (int) $offer->requested_quantity,
            'available_quantity' => (int) $offer->available_quantity,
            'currency' => 'USD',
            'unit_cost' => intdiv($scaled, 10000).'.'.str_pad((string) ($scaled % 10000), 4, '0', STR_PAD_LEFT),
            'date_code' => $offer->date_code,
            'lead_time' => $offer->lead_time,
            'part_condition' => $offer->part_condition,
        ];

        if ($offer->packaging !== null && $offer->packaging !== '') {
            $payload['packaging'] = $offer->packaging;
        }

        $remote = $this->client->supplierOffer($offer->external_key);
        if ($remote === null) {
            if ($offer->sync_status !== 'pending' || $offer->erp_proposal_id !== null) {
                throw new RuntimeException('Missing remote offer requires manual reconciliation.');
            }
            if (! config('erp.writes_enabled', false)) {
                return $offer;
            }
            $claimed = DB::table('supplier_offer_records')->where('id', $id)
                ->where('sync_status', 'pending')->whereNull('erp_proposal_id')
                ->update(['sync_status' => 'write_uncertain', 'erp_supplier_id' => $payload['supplier_id'],
                    'sync_error' => 'Remote creation intent recorded; reconcile before retry.', 'updated_at' => now()]);
            if ($claimed !== 1) {
                throw new RuntimeException('Offer already claimed; reconcile before retry.');
            }
            $this->client->createSupplierOffer($payload);
            $remote = $this->client->supplierOffer($offer->external_key);
        }

        if ($remote === null) {
            throw new RuntimeException('Remote offer could not be verified.');
        }
        foreach ($payload as $key => $value) {
            if (in_array($key, ['supplier_code', 'unit_cost'], true)) {
                continue;
            }
            if (! array_key_exists($key, $remote) || $remote[$key] !== $value) {
                throw new RuntimeException('Remote offer mismatch: '.$key);
            }
        }
        if ($this->decimalScaled($remote['unit_cost'] ?? null, 4) !== $scaled
            || $this->decimalScaled($remote['total_cost'] ?? null, 2)
                !== intdiv($scaled * $payload['quantity'] + 50, 100)
            || ($remote['proposal_status'] ?? null) !== 0
            || ! is_int($remote['proposal_id'] ?? null) || $remote['proposal_id'] < 1
            || ! is_int($remote['line_id'] ?? null) || $remote['line_id'] < 1
            || ! is_string($remote['proposal_reference'] ?? null) || trim($remote['proposal_reference']) === '') {
            throw new RuntimeException('Remote offer pricing, status or identity mismatch.');
        }

        return DB::transaction(function () use ($id, $remote, $payload) {
            $current = DB::table('supplier_offer_records')->where('id', $id)->lockForUpdate()->first();
            foreach (['erp_supplier_id' => $payload['supplier_id'], 'erp_proposal_id' => $remote['proposal_id'],
                'erp_line_id' => $remote['line_id']] as $field => $value) {
                if ($current->$field !== null && (int) $current->$field !== $value) {
                    throw new RuntimeException('Existing ERP mapping conflict.');
                }
            }
            DB::table('supplier_offer_records')->where('id', $id)->update([
                'erp_supplier_id' => $payload['supplier_id'],
                'erp_proposal_id' => $remote['proposal_id'],
                'erp_line_id' => $remote['line_id'],
                'erp_reference' => $remote['proposal_reference'],
                'sync_status' => 'synced',
                'sync_error' => null,
                'synced_at' => now(),
                'updated_at' => now(),
            ]);

            return DB::table('supplier_offer_records')->where('id', $id)->first();
        });
    }

    private function decimalScaled(mixed $value, int $places): int
    {
        if (! is_string($value) || ! preg_match('/^(\d{1,12})(?:\.(\d{1,8}))?$/D', $value, $matches)) {
            throw new RuntimeException('Invalid remote decimal.');
        }
        $fraction = $matches[2] ?? '';
        if (trim(substr($fraction, $places), '0') !== '') {
            throw new RuntimeException('Unexpected remote decimal precision.');
        }

        return (int) ($matches[1].str_pad(substr($fraction, 0, $places), $places, '0'));
    }
}
