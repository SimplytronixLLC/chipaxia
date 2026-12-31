<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Quotations\SupplierOfferService;
use App\Support\Notify;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class VendorNetworkController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $approved = $user->canUploadStock();
        $requirements = $approved ? DB::table('vendor_invitations as v')
            ->join('sourcing_requests as r', 'r.id', '=', 'v.sourcing_request_id')
            ->where('v.user_id', $user->id)->where('v.status', 'open')
            ->whereIn('r.status', ['open', 'sourcing', 'quoted'])
            ->select('v.id', 'r.part_number', 'r.manufacturer', 'r.quantity')
            ->orderByDesc('v.id')->paginate(25) : null;
        $offers = $approved ? DB::table('vendor_responses as o')
            ->join('vendor_invitations as v', 'v.id', '=', 'o.vendor_invitation_id')
            ->join('sourcing_requests as r', 'r.id', '=', 'v.sourcing_request_id')
            ->where('v.user_id', $user->id)
            ->select('o.id', 'o.available_quantity', 'o.cost', 'o.date_code', 'o.lead_time', 'o.status', 'r.part_number')
            ->orderByDesc('o.id')->limit(100)->get() : [];

        return Inertia::render('Vendor/Index', ['approved' => $approved, 'requirements' => $requirements, 'offers' => $offers]);
    }

    public function respond(Request $request, int $invitation): RedirectResponse
    {
        abort_unless($request->user()->canUploadStock(), 403);
        $data = $request->validate([
            'available_quantity' => 'required|integer|min:1|max:1000000',
            'cost' => 'required|decimal:0,4|min:0.0001|max:999999',
            'date_code' => 'required|string|max:80',
            'lead_time' => 'required|string|max:100',
            'part_condition' => 'required|in:Original New,NOS,Original New - Open Packaging,Refurbished,Used/Pulled,Other',
            'packaging' => 'nullable|string|max:100',
        ]);
        DB::transaction(function () use ($request, $invitation, $data) {
            $v = DB::table('vendor_invitations')->where('id', $invitation)
                ->where('user_id', $request->user()->id)->lockForUpdate()->first();
            abort_unless($v !== null, 404);
            abort_unless($v->status === 'open', 409);
            $rfq = DB::table('sourcing_requests')->where('id', $v->sourcing_request_id)->lockForUpdate()->first();
            abort_unless($rfq && in_array($rfq->status, ['open', 'sourcing', 'quoted'], true), 409);
            DB::table('vendor_responses')->insert($data + [
                'vendor_invitation_id' => $v->id, 'external_key' => (string) Str::uuid(),
                'status' => 'submitted', 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('vendor_invitations')->where('id', $v->id)->update(['status' => 'responded', 'updated_at' => now()]);
        });

        return back();
    }

    public function adminIndex(): Response
    {
        return Inertia::render('Vendor/Admin', [
            'links' => DB::table('vendor_erp_links')->select('user_id', 'supplier_reference')->get(),
            'mappings' => DB::table('erp_supplier_mappings')->where('active', true)->select('supplier_reference', 'erp_supplier_code')->orderBy('supplier_reference')->limit(500)->get(),
            'vendors' => User::query()->where('account_status', 'approved')->whereIn('account_type', ['stockist', 'distributor'])->select('id', 'company', 'name')->orderBy('company')->limit(500)->get(),
            'rfqs' => DB::table('sourcing_requests')->whereIn('status', ['open', 'sourcing', 'quoted'])->select('id', 'reference', 'part_number', 'manufacturer', 'quantity')->orderByDesc('id')->limit(100)->get(),
            'offers' => DB::table('vendor_responses as o')->join('vendor_invitations as v', 'v.id', '=', 'o.vendor_invitation_id')->join('users as u', 'u.id', '=', 'v.user_id')->join('sourcing_requests as r', 'r.id', '=', 'v.sourcing_request_id')->select('o.*', 'u.company', 'v.user_id', 'r.part_number', 'r.reference')->orderByDesc('o.id')->limit(100)->get(),
        ]);
    }

    public function recommend(Request $request): JsonResponse
    {
        $data = $request->validate(['rfq_id' => 'required|integer|exists:sourcing_requests,id']);
        $rfq = DB::table('sourcing_requests')->where('id', $data['rfq_id'])->first();
        abort_unless($rfq && in_array($rfq->status, ['open', 'sourcing', 'quoted'], true), 422);
        $matches = DB::table('vendor_responses as o')
            ->join('vendor_invitations as v', 'v.id', '=', 'o.vendor_invitation_id')
            ->join('sourcing_requests as r', 'r.id', '=', 'v.sourcing_request_id')
            ->join('users as u', 'u.id', '=', 'v.user_id')
            ->where('r.part_number', $rfq->part_number)
            ->where('r.manufacturer', $rfq->manufacturer)
            ->where('u.account_status', 'approved')
            ->whereIn('u.account_type', ['stockist', 'distributor'])
            ->where('o.created_at', '>=', now()->subDays(90))
            ->select('u.id', 'u.company')
            ->selectRaw('COUNT(*) as historical_offers, MAX(o.created_at) as last_offer_at')
            ->groupBy('u.id', 'u.company')->orderByDesc('last_offer_at')->limit(50)->get();
        $inventory = DB::table('stock_submissions as s')
            ->join('users as u', 'u.id', '=', 's.user_id')
            ->where('s.part_number', $rfq->part_number)
            ->where('s.manufacturer', $rfq->manufacturer)
            ->where('s.status', 'approved')->where('s.quantity', '>', 0)
            ->where('u.account_status', 'approved')
            ->whereIn('u.account_type', ['stockist', 'distributor'])
            ->select('u.id', 'u.company')
            ->selectRaw('MAX(s.quantity) as reported_quantity')
            ->groupBy('u.id', 'u.company')->orderByDesc('reported_quantity')->limit(50)->get();
        $combined = $matches->keyBy('id');
        foreach ($inventory as $stock) {
            $match = $combined->get($stock->id) ?? (object) ['id' => $stock->id, 'company' => $stock->company, 'historical_offers' => 0, 'last_offer_at' => null];
            $match->reported_quantity = (int) $stock->reported_quantity;
            $combined->put($stock->id, $match);
        }

        return response()->json(['matches' => $combined->values()->take(50)->values(), 'basis' => 'Approved reported inventory and historical offers within 90 days; not current stock confirmation.'])->header('Cache-Control', 'no-store');
    }

    public function invite(Request $request): RedirectResponse
    {
        $data = $request->validate(['rfq_id' => 'required|integer|exists:sourcing_requests,id', 'vendor_ids' => 'required|array|min:1|max:100', 'vendor_ids.*' => 'required|integer|distinct|exists:users,id']);
        DB::transaction(function () use ($data, $request) {
            $rfq = DB::table('sourcing_requests')->where('id', $data['rfq_id'])->lockForUpdate()->first();
            abort_unless($rfq && in_array($rfq->status, ['open', 'sourcing', 'quoted'], true), 409);
            foreach ($data['vendor_ids'] as $id) {
                $vendor = User::findOrFail((int) $id);
                abort_unless($vendor->canUploadStock(), 422);
                $inserted = DB::table('vendor_invitations')->insertOrIgnore(['user_id' => $id, 'sourcing_request_id' => $rfq->id, 'created_by' => $request->user()->id, 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
                if ($inserted && $vendor->hasVerifiedEmail() && config('vendor.rfq_email_enabled')) {
                    $vendorId = $vendor->id;
                    DB::afterCommit(function () use ($vendorId) {
                        $recipient = User::find($vendorId);
                        if ($recipient && $recipient->canUploadStock() && $recipient->hasVerifiedEmail()) {
                            Notify::send($recipient->email, 'Chipaxia: New sourcing requirement', 'A new requirement is available in your vendor workspace: '.url('/vendor'));
                        }
                    });
                }
            }
        });

        return back();
    }

    public function accept(Request $request, int $offer, SupplierOfferService $service): RedirectResponse
    {
        $data = $request->validate(['supplier_reference' => 'required|string|max:150']);
        DB::transaction(function () use ($request, $offer, $service, $data) {
            $response = DB::table('vendor_responses')->where('id', $offer)->lockForUpdate()->first();
            abort_unless($response !== null, 404);
            abort_unless($response->status === 'submitted', 409);
            $invitation = DB::table('vendor_invitations')->where('id', $response->vendor_invitation_id)->first();
            $vendor = User::findOrFail((int) $invitation->user_id);
            abort_unless($vendor->canUploadStock(), 422);
            $mapping = DB::table('vendor_erp_links')->where('user_id', $vendor->id)->first();
            abort_unless($mapping && $mapping->supplier_reference === $data['supplier_reference'], 422, 'Vendor mapping must be confirmed.');
            abort_unless(DB::table('erp_supplier_mappings')->where('supplier_reference', $mapping->supplier_reference)->where('active', true)->exists(), 422, 'Active ERP mapping required.');
            $rfq = DB::table('sourcing_requests')->where('id', $invitation->sourcing_request_id)->lockForUpdate()->first();
            abort_unless($rfq && $response->available_quantity >= $rfq->quantity, 422, 'Full requested quantity required for this workflow.');
            $saved = $service->save([
                'external_key' => $response->external_key,
                'sourcing_request_id' => $rfq->id,
                'supplier_reference' => $mapping->supplier_reference,
                'supplier_quote_reference' => 'VENDOR-'.$response->id,
                'part_number' => $rfq->part_number,
                'manufacturer' => $rfq->manufacturer,
                'requested_quantity' => $rfq->quantity,
                'available_quantity' => $response->available_quantity,
                'date_code' => $response->date_code,
                'lead_time' => $response->lead_time,
                'part_condition' => $response->part_condition,
                'packaging' => $response->packaging,
                'currency' => 'USD',
                'cost' => (string) $response->cost,
            ], (int) $request->user()->id);
            DB::table('vendor_responses')->where('id', $offer)->update(['status' => 'accepted', 'updated_at' => now()]);
        });

        return back();
    }

    public function linkSupplier(Request $request): RedirectResponse
    {
        $data = $request->validate(['user_id' => 'required|integer|exists:users,id', 'supplier_reference' => 'required|string|max:150']);
        DB::transaction(function () use ($data, $request) {
            $vendor = User::query()->lockForUpdate()->findOrFail((int) $data['user_id']);
            abort_unless($vendor->canUploadStock(), 422);
            abort_unless(DB::table('erp_supplier_mappings')->where('supplier_reference', $data['supplier_reference'])->where('active', true)->exists(), 422);
            $existing = DB::table('vendor_erp_links')->where('user_id', $vendor->id)->first();
            if ($existing) {
                abort_unless($existing->supplier_reference === $data['supplier_reference'], 409, 'Existing mapping requires manual reconciliation.');

                return;
            }
            abort_if(DB::table('vendor_erp_links')->where('supplier_reference', $data['supplier_reference'])->exists(), 409);
            DB::table('vendor_erp_links')->insert($data + ['created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);
        });

        return back();
    }
}
