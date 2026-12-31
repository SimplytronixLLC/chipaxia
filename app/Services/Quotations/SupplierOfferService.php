<?php

namespace App\Services\Quotations;

use App\Jobs\SyncSupplierOffer;
use App\Models\SourcingRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class SupplierOfferService
{
    /** @param array<string, mixed> $input */
    public function save(array $input, int $actorId): object
    {
        $data = Validator::make($input, [
            'external_key' => 'required|uuid',
            'sourcing_request_id' => 'required|integer|exists:sourcing_requests,id',
            'supplier_reference' => 'required|string|max:150',
            'supplier_quote_reference' => 'nullable|string|max:150',
            'part_number' => 'required|string|max:150',
            'manufacturer' => 'required|string|max:150',
            'requested_quantity' => 'required|integer|min:1|max:1000000',
            'available_quantity' => 'required|integer|min:1|max:1000000',
            'date_code' => 'required|string|max:80',
            'lead_time' => 'required|string|max:100',
            'part_condition' => 'required|in:Original New,NOS,Original New - Open Packaging,Refurbished,Used/Pulled,Other',
            'packaging' => 'nullable|string|max:100',
            'currency' => 'required|in:USD',
            'cost' => 'required|string|max:12',
        ])->validate();

        try {
            $cost = QuotationPricing::parseUnit($data['cost']);
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['cost' => $e->getMessage()]);
        }
        if ($cost <= 0) {
            throw ValidationException::withMessages(['cost' => 'Supplier cost must be positive.']);
        }
        unset($data['cost']);
        $data['external_key'] = strtolower($data['external_key']);
        $data['supplier_quote_reference'] = $data['supplier_quote_reference'] ?? null;
        $data['packaging'] = isset($data['packaging']) ? (trim($data['packaging']) ?: null) : null;
        $data['unit_cost_scaled'] = $cost;
        $data['created_by'] = $actorId;

        return DB::transaction(function () use ($data) {
            $rfq = SourcingRequest::query()->lockForUpdate()->findOrFail((int) $data['sourcing_request_id']);
            if (! in_array($rfq->status, ['open', 'sourcing', 'quoted'], true)) {
                throw ValidationException::withMessages(['sourcing_request_id' => 'Select an active RFQ.']);
            }
            $existing = DB::table('supplier_offer_records')->where('external_key', $data['external_key'])->first();
            if ($existing) {
                foreach ($data as $key => $value) {
                    if (($existing->$key === null) !== ($value === null) || (string) $existing->$key !== (string) $value) {
                        throw ValidationException::withMessages(['external_key' => 'Offer key already used with different data.']);
                    }
                }

                return $existing;
            }
            $id = DB::table('supplier_offer_records')->insertGetId($data + [
                'sync_status' => 'pending',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            if (config('erp.enabled')) {
                $connection = config('queue.connections.database.connection') ?: config('database.default');
                if ($connection !== DB::connection()->getName()
                    || config('queue.connections.database.driver') !== 'database') {
                    throw new \RuntimeException('Supplier offer queue must share the application database.');
                }
                Queue::connection('database')->push(
                    (new SyncSupplierOffer($id))->beforeCommit(), '', 'erp'
                );
            }

            return DB::table('supplier_offer_records')->where('id', $id)->first();
        });
    }
}
