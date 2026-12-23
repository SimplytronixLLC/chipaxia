<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Part;
use App\Models\Replacement;
use App\Models\SourcingRequest;
use App\Models\StockOffer;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Admin/Dashboard', [
            'stats' => [
                'tracked_parts' => Part::count(),
                'verified_lots' => StockOffer::active()->verified()->count(),
                'verified_replacements' => Replacement::count(),
                'open_rfqs' => SourcingRequest::where('status', 'open')->count(),
            ],
            'recent_rfqs' => SourcingRequest::latest()
                ->take(8)
                ->get(['id', 'part_number as mpn', 'manufacturer', 'quantity', 'target_price', 'status', 'created_at']),
            'recent_lots' => StockOffer::with('part:id,part_number,manufacturer')
                ->latest()
                ->take(6)
                ->get(),
        ]);
    }
}