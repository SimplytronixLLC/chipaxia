<?php

namespace App\Http\Controllers;

use App\Models\Part;
use App\Models\AlternateCandidate;
use App\Models\Replacement;
use App\Models\StockOffer;
use App\Support\ChipaxiaPresenter;
use Illuminate\Http\Request;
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
            ->withQueryString()
            ->through(fn (Part $part) => ChipaxiaPresenter::part($part, $userId));

        $expansion = null;
        $mpn = trim($filters['q'] ?? '');
        if (config('harvest.catalog_expansion.enabled')
            && config('queue.default') === 'database'
            && $parts->total() === 0
            && !filled($filters['status'] ?? null) && !filled($filters['category'] ?? null)
            && empty($filters['in_stock']) && empty($filters['has_replacement'])
            && preg_match('/^[A-Za-z0-9][A-Za-z0-9.+#_\/-]{2,119}$/D', $mpn)
            && preg_match('/[0-9]/', $mpn)) {
            $key = \App\Jobs\ExpandCatalogMpn::key($mpn);
            $expansion = \Illuminate\Support\Facades\Cache::get($key);
            if (!$expansion) {
                $expansion = \Illuminate\Support\Facades\Cache::lock('catalog-expansion:admission', 10)->get(function () use ($key, $mpn) {
                    $cache = \Illuminate\Support\Facades\Cache::class;
                    if ($state = $cache::get($key)) return $state;
                    $counter = 'catalog-expansion:daily:'.now()->toDateString();
                    $cache::add($counter, 0, now()->addDays(2));
                    if ((int) $cache::get($counter) >= config('harvest.catalog_expansion.daily_requests')) return 'unavailable';
                    $cache::increment($counter);
                    $cache::put($key, 'pending', now()->addMinutes(15));
                    $requestId = null;
                    try {
                        $requestId = \Illuminate\Support\Facades\DB::table('catalog_expansion_requests')->insertGetId(['mpn'=>strtoupper($mpn), 'outcome'=>'pending', 'created_at'=>now(), 'updated_at'=>now()]);
                        \App\Jobs\ExpandCatalogMpn::dispatch($mpn, $requestId)->onConnection('database')->onQueue('catalog-expansion');
                    } catch (\Throwable) {
                        if ($requestId) \Illuminate\Support\Facades\DB::table('catalog_expansion_requests')->where('id', $requestId)->update(['outcome'=>'dispatch_failed','updated_at'=>now()]);
                        $cache::put($key, 'unavailable', now()->addMinutes(15));
                        return 'unavailable';
                    }
                    return 'pending';
                }) ?: 'unavailable';
            }
        }

        return Inertia::render('Catalog/Index', [
            'expansion' => $expansion,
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
            ->filter(fn ($a) => count($a->matched_specs ?? []) >= 3 && empty($a->different_specs) && empty($a->unknown_specs))
            ->take(2)->map(fn ($a) => [
                'id' => $a->id,
                'part_id' => $a->candidatePart->id,
                'part_number' => $a->candidatePart->part_number,
                'manufacturer' => $a->candidatePart->manufacturer,
                'package_type' => $a->candidatePart->package_type,
                'spec_comparison' => app(\App\Services\AlternateDiscoveryService::class)->publicSpecComparison($part, $a->candidatePart),
                'stock' => $a->candidatePart->activeStockOffers->sum('quantity'),
                'price' => $a->candidatePart->activeStockOffers->min('unit_price'),
            ])->values();

        $quantity = max(1, min(100000000, (int) $request->query('qty', 100)));
        return Inertia::render('Catalog/Show', [
            'required_quantity' => $quantity,
            'discovered_alternates' => $alternates,
            'ordering_variants' => app(\App\Services\AlternateDiscoveryService::class)->orderingVariants($part, $quantity),
            'part' => ChipaxiaPresenter::part($part, $request->user()?->id),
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
}
