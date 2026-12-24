<?php

namespace App\Http\Controllers;

use App\Models\Part;
use App\Models\Replacement;
use App\Models\SourcingRequest;
use App\Models\StockOffer;
use App\Support\ChipaxiaPresenter;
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

        return Inertia::render('Welcome', [
            'stats' => [
                'tracked_parts' => Part::count(),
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
