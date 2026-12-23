<?php

namespace App\Http\Controllers;

use App\Models\StockOffer;
use App\Support\ChipaxiaPresenter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SurplusController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'source_type' => ['nullable', 'string', 'max:50'],
            'verification' => ['nullable', 'string', 'max:50'],
            'region' => ['nullable', 'string', 'max:80'],
        ]);

        $term = filled($filters['q'] ?? null) ? trim($filters['q']) : null;

        $offers = StockOffer::query()
            ->active()
            ->with('part')
            ->when($term, function ($query) use ($term) {
                // Grouped so the OR cannot escape the active() filter.
                $query->where(fn ($q) => $q->where('lot_code', 'like', "%{$term}%")
                    ->orWhere('supplier_code', 'like', "%{$term}%")
                    ->orWhereHas('part', fn ($p) => $p->search($term)));
            })
            ->when(filled($filters['source_type'] ?? null), fn ($q) => $q->where('source_type', $filters['source_type']))
            ->when(filled($filters['verification'] ?? null), fn ($q) => $q->where('verification_level', $filters['verification']))
            ->when(filled($filters['region'] ?? null), fn ($q) => $q->where('region', 'like', "%{$filters['region']}%"))
            ->orderByDesc('id')
            ->get()
            ->map(fn (StockOffer $o) => ChipaxiaPresenter::offer($o))
            ->values()
            ->all();

        return Inertia::render('Surplus/Index', [
            'offers' => $offers,
            'source_types' => StockOffer::active()->distinct()->orderBy('source_type')->pluck('source_type')->all(),
            'regions' => StockOffer::active()->whereNotNull('region')->distinct()->orderBy('region')->pluck('region')->all(),
            'filters' => [
                'q' => $filters['q'] ?? '',
                'source_type' => $filters['source_type'] ?? '',
                'verification' => $filters['verification'] ?? '',
                'region' => $filters['region'] ?? '',
            ],
            'stats' => [
                'lots' => StockOffer::active()->count(),
                'units' => StockOffer::active()->sum('quantity'),
                'anonymous_suppliers' => StockOffer::active()->distinct()->count('supplier_code'),
            ],
        ]);
    }

    public function show(StockOffer $offer): Response
    {
        abort_unless($offer->is_active, 404);

        $offer->load('part.activeStockOffers');

        $otherLots = StockOffer::active()
            ->where('part_id', $offer->part_id)
            ->where('id', '!=', $offer->id)
            ->with('part')
            ->get()
            ->map(fn (StockOffer $o) => ChipaxiaPresenter::offer($o))
            ->all();

        return Inertia::render('Surplus/Show', [
            'offer' => ChipaxiaPresenter::offer($offer),
            'other_lots' => $otherLots,
        ]);
    }
}
