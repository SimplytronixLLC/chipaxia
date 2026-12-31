<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SourcingLog;
use App\Models\StockOffer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;

class SourcingLogController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'part_id' => ['required', 'integer', 'exists:parts,id'],
            'sourcing_request_id' => ['nullable', 'integer', 'exists:sourcing_requests,id'],
            'vendor_name' => ['required', 'string', 'max:160'],
            'channel' => ['required', 'string', 'in:distributor,broker_call,manual_web'],
            'status' => ['required', 'string', 'in:found,rfq_sent,lead_time_only,no_stock'],
            'quoted_qty' => ['nullable', 'integer', 'min:0'],
            'unit_price' => ['nullable', 'required_if_accepted:promote_to_surplus', 'numeric', 'min:0'],
            'lead_time_days' => ['nullable', 'integer', 'min:0'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'promote_to_surplus' => ['sometimes', 'boolean'],
        ]);

        DB::transaction(function () use ($request, $validated) {
            SourcingLog::create([
                'part_id' => $validated['part_id'],
                'sourcing_request_id' => $validated['sourcing_request_id'] ?? null,
                'vendor_name' => $validated['vendor_name'],
                'channel' => $validated['channel'],
                'status' => $validated['status'],
                'quoted_qty' => $validated['quoted_qty'] ?? null,
                'unit_price' => $validated['unit_price'] ?? null,
                'lead_time_days' => $validated['lead_time_days'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'checked_by' => $request->user()?->email ?? $request->user()?->name ?? 'admin',
            ]);

            if (
                ($validated['status'] ?? null) === 'found'
                && ! empty($validated['promote_to_surplus'])
                && ! empty($validated['quoted_qty'])
            ) {
                StockOffer::create([
                    'part_id' => $validated['part_id'],
                    'lot_code' => 'MKT-'.now()->format('Ymd').'-'.Str::upper(Str::random(6)),
                    // Never derived from the vendor name: supplier codes are public.
                    'supplier_code' => 'SRC-'.Str::upper(Str::random(6)),
                    'source_type' => 'unclassified',
                    'is_active' => false,
                    'quantity' => (int) $validated['quoted_qty'],
                    'unit_price' => (float) $validated['unit_price'],
                    'date_code' => null,
                ]);
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Market check logged.']);

        return back();
    }
}
