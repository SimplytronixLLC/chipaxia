<?php

namespace App\Http\Controllers;

use App\Models\Part;
use App\Models\Replacement;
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

        $parts = Part::query()
            ->search($filters['q'] ?? null)
            ->with(['activeStockOffers', 'originalReplacements.replacementPart', 'savedBy'])
            ->when(filled($filters['status'] ?? null), fn ($q) => $q->where('lifecycle_status', $filters['status']))
            ->when(filled($filters['category'] ?? null), fn ($q) => $q->where('category', $filters['category']))
            ->when(($filters['in_stock'] ?? false), fn ($q) => $q->whereHas('activeStockOffers'))
            ->when(($filters['has_replacement'] ?? false), fn ($q) => $q->whereHas('originalReplacements'))
            ->get();

        $userId = $request->user()?->id;

        $items = $parts->map(fn (Part $part) => ChipaxiaPresenter::part($part, $userId))->values();

        $items = (match ($filters['sort'] ?? 'lifecycle') {
            'part_number' => $items->sortBy('part_number'),
            'stock' => $items->sortByDesc('total_stock'),
            'price' => $items->sortBy(fn ($item) => $item['best_price'] ?? PHP_FLOAT_MAX),
            default => $items->sortBy(fn ($item) => [
                'eol' => 0, 'obsolete' => 1, 'hard_to_find' => 2, 'nrnd' => 3, 'active' => 4,
            ][$item['lifecycle_status']] ?? 5),
        })->values()->all();

        return Inertia::render('Catalog/Index', [
            'parts' => $items,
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

        return Inertia::render('Catalog/Show', [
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
