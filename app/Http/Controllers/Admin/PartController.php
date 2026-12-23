<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Part;
use App\Services\MarketCheckContextService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PartController extends Controller
{
    public function index(Request $request, MarketCheckContextService $marketContext): Response
    {
        $search = trim((string) $request->string('search'));
        $lifecycle = trim((string) $request->string('lifecycle'));

        $parts = Part::query()
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('part_number', 'like', "%{$search}%")
                        ->orWhere('manufacturer', 'like', "%{$search}%");
                });
            })
            ->when($lifecycle !== '', fn ($query) => $query->where('lifecycle_status', $lifecycle))
            ->orderBy('part_number')
            ->paginate(25)
            ->withQueryString();

        $partIds = collect($parts->items())->pluck('id');
        $context = $marketContext->forPartIds($partIds);

        return Inertia::render('Admin/Parts/Index', [
            'parts' => $parts,
            'filters' => [
                'search' => $search,
                'lifecycle' => $lifecycle,
            ],
            'recentLogsByPart' => $context['recentLogsByPart'],
            'alternatesByPart' => $context['alternatesByPart'],
        ]);
    }
}