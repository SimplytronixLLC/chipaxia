<?php

namespace App\Http\Controllers;

use App\Models\Part;
use App\Models\Replacement;
use App\Models\SourcingRequest;
use App\Models\StockOffer;
use App\Support\ChipaxiaPresenter;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    public function index(): Response
    {
        // Query only what is shown: the catalog can hold many thousands of parts.
        $featured = Part::with([
            'activeStockOffers',
            'originalReplacements.replacementPart',
            'savedBy',
        ])->where('featured', true)->orderBy('id')->take(6)->get();

        $recentLots = StockOffer::active()->verified()
            ->with('part')
            ->latest('id')
            ->take(4)
            ->get()
            ->map(fn ($offer) => ChipaxiaPresenter::offer($offer))
            ->all();

        $network = DB::table('network_inventory_staging')
            ->join('parts', 'parts.id', '=', 'network_inventory_staging.part_id')
            ->where('inventory_status', 'pending_confirmation')
            ->where('quantity', '>', 0);
        $coverage = (clone $network)->selectRaw('COUNT(*) as records, COUNT(DISTINCT part_id) as matched_parts')->first();

        return Inertia::render('Welcome', [
            'stats' => [
                'tracked_parts' => Part::count(),
                'network_matched_parts' => (int) $coverage->matched_parts,
                'network_inventory_records' => (int) $coverage->records,
                'verified_lots' => StockOffer::active()->verified()->count(),
                'available_units' => StockOffer::active()->verified()->sum('quantity'),
                'verified_replacements' => Replacement::where('confidence', 'verified')->count(),
                'sourcing_requests' => SourcingRequest::count(),
                'anonymous_suppliers' => StockOffer::active()->verified()->distinct()->count('supplier_code'),
            ],
            'featured_parts' => $featured->map(fn (Part $part) => ChipaxiaPresenter::part($part))->all(),
            'recent_lots' => $recentLots,
        ]);
    }
}
