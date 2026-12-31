<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Erp\DolibarrClient;
use App\Services\Erp\SupplierOfferSyncService;
use App\Services\Quotations\SupplierOfferService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SupplierOfferController extends Controller
{
    public function index(Request $request): \Illuminate\Http\JsonResponse
    {
        $data = $request->validate(['rfq_id' => 'required|integer|exists:sourcing_requests,id']);

        return response()->json(DB::table('supplier_offer_records')
            ->where('sourcing_request_id', $data['rfq_id'])
            ->orderByDesc('id')->paginate(100))->header('Cache-Control', 'no-store');
    }

    public function store(Request $request, SupplierOfferService $service): \Illuminate\Http\JsonResponse
    {
        $offer = $service->save($request->all(), (int) $request->user()->id);

        return response()->json($offer)->header('Cache-Control', 'no-store');
    }

    public function reconcile(int $offer, DolibarrClient $client, SupplierOfferSyncService $service): \Illuminate\Http\JsonResponse
    {
        $row = DB::table('supplier_offer_records')->where('id', $offer)->first();
        abort_unless($row !== null, 404);
        abort_unless(config('erp.enabled'), 503, 'ERP disabled.');
        try {
            if ($client->supplierOffer($row->external_key) === null) {
                return response()->json(['message' => 'No remote offer found. No write attempted.'], 409);
            }
            // Reconciliation must never create a remote record, even if it disappears between reads.
            $previous = config('erp.writes_enabled');
            config(['erp.writes_enabled' => false]);
            try {
                $result = $service->sync($offer);
            } finally {
                config(['erp.writes_enabled' => $previous]);
            }
            abort_unless($result instanceof \stdClass && $result->sync_status === 'synced', 409, 'Remote offer not verified.');

            return response()->json($result)->header('Cache-Control', 'no-store');
        } catch (\RuntimeException $e) {
            return response()->json(['message' => 'ERP reconciliation failed. Review remote record before retry.'], 409);
        }
    }
}
