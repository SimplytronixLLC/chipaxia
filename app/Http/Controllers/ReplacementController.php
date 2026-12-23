<?php

namespace App\Http\Controllers;

use App\Models\Replacement;
use App\Support\ChipaxiaPresenter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReplacementController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'compatibility' => ['nullable', 'string', 'max:50'],
            'confidence' => ['nullable', 'string', 'max:50'],
        ]);

        $term = filled($filters['q'] ?? null) ? trim($filters['q']) : null;

        $replacements = Replacement::query()
            ->with([
                'originalPart.activeStockOffers',
                'replacementPart.activeStockOffers',
            ])
            ->when($term, function ($query) use ($term) {
                $query->where(fn ($group) => $group
                    ->whereHas('originalPart', fn ($q) => $q->search($term))
                    ->orWhereHas('replacementPart', fn ($q) => $q->search($term)));
            })
            ->when(filled($filters['compatibility'] ?? null), fn ($q) => $q->where('compatibility', $filters['compatibility']))
            ->when(filled($filters['confidence'] ?? null), fn ($q) => $q->where('confidence', $filters['confidence']))
            ->get()
            ->map(fn (Replacement $r) => ChipaxiaPresenter::replacement($r))
            ->values()
            ->all();

        return Inertia::render('Replacements/Index', [
            'replacements' => $replacements,
            'filters' => [
                'q' => $filters['q'] ?? '',
                'compatibility' => $filters['compatibility'] ?? '',
                'confidence' => $filters['confidence'] ?? '',
            ],
            'summary' => [
                'total' => Replacement::count(),
                'verified' => Replacement::where('confidence', 'verified')->count(),
                'form_fit_function' => Replacement::where('compatibility', 'form_fit_function')->count(),
            ],
        ]);
    }
}
