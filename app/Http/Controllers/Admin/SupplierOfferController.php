<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Quotations\SupplierOfferService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SupplierOfferController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate(['rfq_id' => 'required|integer|exists:sourcing_requests,id']);
        return response()->json(DB::table('supplier_offer_records')
            ->where('sourcing_request_id', $data['rfq_id'])
            ->orderByDesc('id')->paginate(100))->header('Cache-Control', 'no-store');
    }

    public function store(Request $request, SupplierOfferService $service)
    {
        $offer = $service->save($request->all(), (int) $request->user()->id);
        return response()->json($offer)->header('Cache-Control', 'no-store');
    }
}
