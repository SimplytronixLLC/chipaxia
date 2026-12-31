<?php

namespace App\Http\Controllers;

use App\Models\AlternateCandidate;
use App\Models\Part;
use App\Models\Replacement;
use App\Models\StockOffer;
use App\Services\AlternateDiscoveryService;
use App\Support\ChipaxiaPresenter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class CatalogController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', 'max:40'],
            'category' => ['nullable', 'string', 'max:80'],
            'in_stock' => ['nullable', 'boolean'],
            'has_replacement' => ['nullable', 'boolean'],
            'sort' => ['nullable', 'string', 'in:part_number,stock,price,lifecycle'],
        ]);

        $query = Part::query()
            ->search($filters['q'] ?? null)
            ->with(['activeStockOffers', 'originalReplacements.replacementPart', 'savedBy'])
            ->when(filled($filters['status'] ?? null), fn ($q) => $q->where('lifecycle_status', $filters['status']))
            ->when(filled($filters['category'] ?? null), fn ($q) => $q->where('category', $filters['category']))
            ->when(($filters['in_stock'] ?? false), fn ($q) => $q->whereHas('activeStockOffers'))
            ->when(($filters['has_replacement'] ?? false), fn ($q) => $q->whereHas('originalReplacements'));

        // Sorted and paged in the database, so only one page is ever loaded.
        match ($filters['sort'] ?? 'lifecycle') {
            'part_number' => $query->orderBy('part_number'),
            'stock' => $query->withSum('activeStockOffers', 'quantity')
                ->orderByDesc('active_stock_offers_sum_quantity'),
            'price' => $query->withMin('activeStockOffers', 'unit_price')
                ->orderByRaw('active_stock_offers_min_unit_price is null')
                ->orderBy('active_stock_offers_min_unit_price'),
            default => $query->orderByRaw(
                "case lifecycle_status when 'eol' then 0 when 'obsolete' then 1 when 'hard_to_find' then 2 when 'nrnd' then 3 when 'active' then 4 else 5 end"
            ),
        };

        $userId = $request->user()?->id;

        $parts = $query->orderBy('id')
            ->paginate(25)
            ->withQueryString();

        $planning = $this->planningQuantities($parts->getCollection()->pluck('id')->all());
        $parts->through(fn (Part $part) => ChipaxiaPresenter::part($part, $userId) + ['planning_quantity' => isset($planning[$part->id]) ? (int) $planning[$part->id] : null]);

        return Inertia::render('Catalog/Index', [
            'parts' => $parts,
            'stats' => [
                'tracked' => Part::count(),
                'with_lots' => StockOffer::active()->distinct()->count('part_id'),
                'with_replacements' => Replacement::distinct()->count('original_part_id'),
            ],
            'categories' => Part::distinct()->orderBy('category')->pluck('category')->all(),
            'statuses' => ['eol', 'obsolete', 'hard_to_find', 'nrnd', 'active'],
            'filters' => [
                'q' => $filters['q'] ?? '',
                'status' => $filters['status'] ?? '',
                'category' => $filters['category'] ?? '',
                'in_stock' => (bool) ($filters['in_stock'] ?? false),
                'has_replacement' => (bool) ($filters['has_replacement'] ?? false),
                'sort' => $filters['sort'] ?? 'lifecycle',
            ],
        ]);
    }

    public function show(Request $request, Part $part): Response
    {
        $part->load([
            'activeStockOffers',
            'originalReplacements.replacementPart.activeStockOffers',
            'replacementFor.originalPart',
            'savedBy',
        ]);

        $related = Part::where('category', $part->category)
            ->where('id', '!=', $part->id)
            ->with(['activeStockOffers', 'originalReplacements.replacementPart'])
            ->take(4)
            ->get()
            ->map(fn (Part $p) => ChipaxiaPresenter::part($p, $request->user()?->id))
            ->all();

        // Discovery is a shortlist, not a verified cross-reference.
        $alternates = AlternateCandidate::query()
            ->where('original_part_id', $part->id)
            ->where('status', 'candidate')
            ->where('compatibility', 'engineering_review')
            ->where('discovery_method', 'catalog_similarity_v4')
            ->where('score', '>=', 85)
            ->whereNotIn('candidate_part_id', $part->originalReplacements->pluck('replacement_part_id'))
            ->with('candidatePart.activeStockOffers')
            ->orderByDesc('score')->orderBy('id')->get()
            ->filter(fn ($a) => count(is_array($a->matched_specs) ? $a->matched_specs : []) >= 3 && empty($a->different_specs) && empty($a->unknown_specs))
            ->take(2)->map(fn ($a) => [
                'id' => $a->id,
                'part_id' => $a->candidatePart->id,
                'part_number' => $a->candidatePart->part_number,
                'manufacturer' => $a->candidatePart->manufacturer,
                'package_type' => $a->candidatePart->package_type,
                'spec_comparison' => app(AlternateDiscoveryService::class)->publicSpecComparison($part, $a->candidatePart),
                'stock' => $a->candidatePart->activeStockOffers->sum('quantity'),
                'price' => $a->candidatePart->activeStockOffers->min('unit_price'),
            ])->values();

        $quantity = max(1, min(100000000, (int) $request->query('qty', 100)));

        return Inertia::render('Catalog/Show', [
            'required_quantity' => $quantity,
            'discovered_alternates' => $alternates,
            'ordering_variants' => app(AlternateDiscoveryService::class)->orderingVariants($part, $quantity),
            'part' => ChipaxiaPresenter::part($part, $request->user()?->id) + ['planning_quantity' => $this->planningQuantities([$part->id])[$part->id] ?? null],
            'offers' => $part->activeStockOffers->map(fn ($offer) => ChipaxiaPresenter::offer($offer))->all(),
            'replacements' => $part->originalReplacements
                ->map(fn (Replacement $r) => ChipaxiaPresenter::replacement($r))
                ->all(),
            'used_as_replacement' => $part->replacementFor
                ->map(fn (Replacement $r) => ChipaxiaPresenter::replacement($r))
                ->all(),
            'related_parts' => $related,
        ]);
    }

    /**
     * @param array<int> $ids
     * @return array<int, int>
     */
    private function planningQuantities(array $ids): array
    {
        return DB::table('network_inventory_staging')
            ->whereIn('part_id', $ids)
            ->where('inventory_status', 'pending_confirmation')
            ->where('quantity', '>', 0)
            ->groupBy('part_id')
            ->selectRaw('part_id, MAX(quantity) as planning_quantity')
            ->pluck('planning_quantity', 'part_id')
            ->map(fn ($quantity) => (int) $quantity)
            ->all();
    }
}
