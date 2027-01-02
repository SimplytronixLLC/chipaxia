<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\SyncCustomerQuotation;
use App\Services\Erp\CustomerQuotationSync;
use App\Services\Quotations\QuotationPricing;
use App\Services\Quotations\QuotationTax;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class QuotationSyncController extends Controller
{
    public function store(Request $request, int $quotation): RedirectResponse
    {
        $request->validate(['confirmed' => 'required|accepted']);
        abort_unless(config('erp.enabled') && config('erp.writes_enabled'), 503);
        abort_unless(config('queue.connections.database.driver') === 'database'
            && (config('queue.connections.database.connection') ?: config('database.default')) === config('database.default'), 503);
        DB::transaction(function () use ($request, $quotation) {
            $q = DB::table('sales_quotations')->where('id', $quotation)->lockForUpdate()->first();
            abort_unless($q !== null, 404);
            if (! ($q->status === 'draft' && $q->currency === 'USD' && $q->tax_confirmed_at
                && $q->external_key === null && $q->erp_sync_status === 'pending')) {
                throw ValidationException::withMessages([
                    'erp' => 'Quotation is not ready, tax is unconfirmed, or ERP synchronization has already been requested.',
                ]);
            }
            $rfq = DB::table('sourcing_requests')->where('id', $q->sourcing_request_id)->lockForUpdate()->first();
            $link = DB::table('erp_rfq_links')->where('sourcing_request_id', $q->sourcing_request_id)->lockForUpdate()->first();
            if (! $rfq || ! $link || $link->status !== 'synced' || ! $link->erp_thirdparty_id || ! $link->erp_contact_id) {
                throw ValidationException::withMessages([
                    'erp' => 'ERP customer synchronization is incomplete. Check ERP Integration and retry when the customer and contact are synchronized.',
                ]);
            }
            if (! ($q->customer_company === $rfq->company && $q->customer_email === $rfq->contact_email
                && $q->customer_name === $rfq->contact_name && $q->country_code === $rfq->country_code)) {
                throw ValidationException::withMessages([
                    'erp' => 'Customer details have changed since quotation creation. Review the RFQ and quotation before proceeding.',
                ]);
            }
            $uuid = (string) Str::uuid();
            $payload = ['quote_uuid' => $uuid, 'rfq_reference' => $rfq->reference, 'currency' => 'USD',
                'customer_id' => (int) $link->erp_thirdparty_id, 'contact_id' => (int) $link->erp_contact_id,
                'valid_until' => substr((string) $q->valid_until, 0, 10),
                'public_terms' => 'Payment: '.$q->payment_terms."\nDelivery: ".$q->delivery_terms, 'lines' => []];
            $money = static fn (int $n): string => intdiv($n, 100).'.'.str_pad((string) ($n % 100), 2, '0', STR_PAD_LEFT);
            $net = $tax = 0;
            $lines = DB::table('sales_quotation_lines')->where('sales_quotation_id', $quotation)->orderBy('position')->lockForUpdate()->get();
            if ($lines->count() < 1 || $lines->count() > 100) {
                throw ValidationException::withMessages([
                    'erp' => 'A quotation must contain between 1 and 100 product lines.',
                ]);
            }
            foreach ($lines as $l) {
                $rate = $l->tax_rate_basis_points === null ? null : (int) $l->tax_rate_basis_points;
                $t = QuotationTax::line((int) $l->unit_price_scaled, (int) $l->quantity, $rate, true);
                $line = [];
                foreach (['part_number', 'manufacturer', 'date_code', 'lead_time', 'part_condition'] as $field) {
                    $line[$field] = $l->$field;
                }
                if (! empty($l->packaging)) {
                    $line['packaging'] = $l->packaging;
                }
                $payload['lines'][] = $line + ['quantity' => (int) $l->quantity, 'unit_price' => QuotationPricing::format((int) $l->unit_price_scaled),
                    'unit_cost' => QuotationPricing::format((int) $l->unit_cost_scaled), 'tax_rate' => $money($rate),
                    'net' => $money($t['net_cents']), 'tax' => $money($t['tax_cents']), 'gross' => $money($t['gross_cents'])];
                $net += $t['net_cents'];
                $tax += $t['tax_cents'];
            }
            $payload += ['net' => $money($net), 'tax' => $money($tax), 'gross' => $money($net + $tax)];
            DB::table('sales_quotations')->where('id', $quotation)->update(['external_key' => $uuid, 'erp_payload' => json_encode($payload, JSON_THROW_ON_ERROR), 'updated_at' => now()]);
            DB::table('sales_quotation_events')->insert(['sales_quotation_id' => $quotation, 'actor_id' => $request->user()->id, 'event' => 'erp_queued', 'details' => json_encode(['uuid' => $uuid], JSON_THROW_ON_ERROR), 'created_at' => now()]);
            Queue::connection('database')->push((new SyncCustomerQuotation($quotation))->beforeCommit(), '', 'erp');
        });

        return redirect()->route('admin.quotations.index');
    }

    public function reconcile(int $quotation, CustomerQuotationSync $service): RedirectResponse
    {
        abort_unless(config('erp.enabled'), 503);
        try {
            $service->sync($quotation, false);
        } catch (\Throwable) {
            return back()->withErrors(['erp' => 'Quotation reconciliation failed; no remote creation attempted.']);
        }

        return redirect()->route('admin.quotations.index');
    }
}
