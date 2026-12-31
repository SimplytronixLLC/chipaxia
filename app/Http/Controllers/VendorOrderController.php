<?php

namespace App\Http\Controllers;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class VendorOrderController extends Controller
{
    private function query(): Builder
    {
        return DB::table('vendor_orders as p')
            ->join('vendor_responses as o', 'o.id', '=', 'p.vendor_response_id')
            ->join('vendor_invitations as v', 'v.id', '=', 'o.vendor_invitation_id')
            ->join('sourcing_requests as r', 'r.id', '=', 'v.sourcing_request_id');
    }

    public function index(Request $request): Response
    {
        abort_unless($request->user()->canUploadStock(), 403);

        return Inertia::render('Vendor/Orders', ['admin' => false, 'eligible' => [],
            'orders' => $this->query()->where('v.user_id', $request->user()->id)
                ->select('p.*', 'r.part_number', 'o.cost')->orderByDesc('p.id')->limit(100)->get()]);
    }

    public function adminIndex(): Response
    {
        return Inertia::render('Vendor/Orders', ['admin' => true,
            'orders' => $this->query()->join('users as u', 'u.id', '=', 'v.user_id')->select('p.*', 'r.part_number', 'o.cost', 'u.company')->orderByDesc('p.id')->limit(100)->get(),
            'eligible' => DB::table('vendor_responses as o')->join('vendor_invitations as v', 'v.id', '=', 'o.vendor_invitation_id')
                ->join('sourcing_requests as r', 'r.id', '=', 'v.sourcing_request_id')->join('supplier_offer_records as s', 's.external_key', '=', 'o.external_key')
                ->where('o.status', 'accepted')->where('s.sync_status', 'synced')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('vendor_orders as p')->whereColumn('p.vendor_response_id', 'o.id'))
                ->select('o.id', 'r.part_number', 'r.quantity')->limit(100)->get()]);
    }

    public function issue(Request $request): RedirectResponse
    {
        $data = $request->validate(['vendor_response_id' => 'required|integer|exists:vendor_responses,id', 'erp_order_reference' => 'required|string|max:150|unique:vendor_orders,erp_order_reference', 'confirmed' => 'accepted']);
        DB::transaction(function () use ($data, $request) {
            $o = DB::table('vendor_responses')->where('id', $data['vendor_response_id'])->lockForUpdate()->first();
            abort_unless($o && $o->status === 'accepted', 422);
            $s = DB::table('supplier_offer_records')->where('external_key', $o->external_key)->where('sync_status', 'synced')->first();
            abort_unless($s !== null, 422);
            abort_if(DB::table('vendor_orders')->where('vendor_response_id', $o->id)->exists(), 409);
            $id = DB::table('vendor_orders')->insertGetId(['vendor_response_id' => $o->id, 'erp_order_reference' => $data['erp_order_reference'], 'quantity' => $s->requested_quantity, 'created_by' => $request->user()->id, 'status' => 'issued', 'inspection_status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
            $this->event($id, $request, 'issued', 'ERP order reference manually confirmed by admin');
        });

        return back();
    }

    public function update(Request $request, int $order): RedirectResponse
    {
        $admin = (bool) $request->user()->is_admin;
        abort_unless($admin || $request->user()->canUploadStock(), 403);
        $data = $request->validate(['action' => 'required|in:acknowledge,ship,receive,pass,fail', 'carrier' => 'required_if:action,ship|nullable|string|max:100', 'tracking_number' => 'required_if:action,ship|nullable|string|max:150']);
        DB::transaction(function () use ($request, $order, $data, $admin) {
            $p = DB::table('vendor_orders')->where('id', $order)->lockForUpdate()->first();
            abort_unless($p !== null, 404);
            $owner = $this->query()->where('p.id', $order)->value('v.user_id');
            abort_unless($admin || (int) $owner === (int) $request->user()->id, 404);
            $action = $data['action'];
            $changes = match ($action) {
                'acknowledge' => ! $admin && $p->status === 'issued' ? ['status' => 'acknowledged'] : null,
                'ship' => ! $admin && $p->status === 'acknowledged' ? ['status' => 'shipped', 'carrier' => $data['carrier'], 'tracking_number' => $data['tracking_number']] : null,
                'receive' => $admin && $p->status === 'shipped' ? ['status' => 'received'] : null,
                'pass', 'fail' => $admin && $p->status === 'received' && $p->inspection_status === 'pending' ? ['inspection_status' => $action === 'pass' ? 'passed' : 'failed'] : null,
                default => null,
            };
            abort_unless($changes !== null, 409);
            DB::table('vendor_orders')->where('id', $order)->update($changes + ['updated_at' => now()]);
            $this->event($order, $request, $action, json_encode($changes, JSON_THROW_ON_ERROR));
        });

        return back();
    }

    private function event(int $id, Request $request, string $event, string $details): void
    {
        DB::table('vendor_order_events')->insert(['vendor_order_id' => $id, 'user_id' => $request->user()->id, 'event' => $event, 'details' => $details, 'created_at' => now(), 'updated_at' => now()]);
    }
}
