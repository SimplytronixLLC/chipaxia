<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class VendorFinanceController extends Controller
{
    public function index(Request $request): Response
    {
        $admin = (bool) $request->user()->is_admin;
        abort_unless($admin || $request->user()->canUploadStock(), 403);
        $query = DB::table('vendor_finance_records as f')
            ->join('vendor_orders as p', 'p.id', '=', 'f.vendor_order_id')
            ->join('vendor_responses as o', 'o.id', '=', 'p.vendor_response_id')
            ->join('vendor_invitations as v', 'v.id', '=', 'o.vendor_invitation_id');
        if (! $admin) {
            $query->where('v.user_id', $request->user()->id);
        }

        return Inertia::render('Vendor/Finance', [
            'admin' => $admin,
            'records' => $query->select('f.id', 'f.invoice_reference', 'f.amount_cents', 'f.paid_cents', 'f.due_date', 'f.verified_at', 'p.erp_order_reference')->orderByDesc('f.id')->paginate(50),
            'orders' => $admin ? DB::table('vendor_orders')->select('id', 'erp_order_reference')->orderByDesc('id')->limit(500)->get() : [],
        ]);
    }

    public function record(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'vendor_order_id' => 'required|integer|exists:vendor_orders,id',
            'invoice_reference' => 'required|string|max:150',
            'amount_cents' => 'required|integer|min:1|max:100000000000',
            'paid_cents' => 'required|integer|min:0|lte:amount_cents',
            'due_date' => 'nullable|date_format:Y-m-d',
            'confirmed' => 'accepted',
        ]);
        DB::transaction(function () use ($data, $request) {
            $order = DB::table('vendor_orders')->where('id', $data['vendor_order_id'])->lockForUpdate()->first();
            abort_unless($order !== null, 404);
            $existing = DB::table('vendor_finance_records')->where('invoice_reference', $data['invoice_reference'])->lockForUpdate()->first();
            $values = ['paid_cents' => $data['paid_cents'], 'due_date' => $data['due_date'] ?? null, 'verified_at' => now(), 'verified_by' => $request->user()->id, 'updated_at' => now()];
            if ($existing) {
                abort_unless((int) $existing->vendor_order_id === (int) $order->id && (int) $existing->amount_cents === (int) $data['amount_cents'], 409, 'Invoice identity or amount mismatch.');
                DB::table('vendor_finance_records')->where('id', $existing->id)->update($values);
            } else {
                DB::table('vendor_finance_records')->insert($values + ['vendor_order_id' => $order->id, 'invoice_reference' => $data['invoice_reference'], 'amount_cents' => $data['amount_cents'], 'created_at' => now()]);
            }
            DB::table('vendor_order_events')->insert(['vendor_order_id' => $order->id, 'user_id' => $request->user()->id, 'event' => 'finance_snapshot', 'details' => json_encode(['invoice_reference' => $data['invoice_reference'], 'amount_cents' => $data['amount_cents'], 'previous_paid_cents' => $existing->paid_cents ?? null, 'paid_cents' => $data['paid_cents']], JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()]);
        });

        return back();
    }
}
