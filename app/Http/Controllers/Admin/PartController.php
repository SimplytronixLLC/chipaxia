<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Part;
use App\Models\Replacement;
use App\Models\SourcingLog;
use App\Models\SourcingRequest;
use App\Services\MarketCheckContextService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PartController extends Controller
{
    /** Type-ahead for the admin forms: the catalog is too large for a dropdown. */
    public function lookup(Request $request): JsonResponse
    {
        $term = trim((string) $request->string('q'));

        if (mb_strlen($term) < 2) {
            return response()->json([]);
        }

        return response()->json(
            Part::where('part_number', 'like', "{$term}%")
                ->orderBy('part_number')
                ->limit(20)
                ->get(['id', 'part_number', 'manufacturer'])
        );
    }

    /** Everything stored about one part, for the admin pop-up. */
    public function details(Part $part): JsonResponse
    {
        return response()->json([
            'part' => $part->toArray(),
            'offers' => $part->stockOffers()->latest('id')->limit(50)->get(),
            'replacements' => Replacement::with(['originalPart:id,part_number,manufacturer', 'replacementPart:id,part_number,manufacturer'])
                ->where('original_part_id', $part->id)
                ->orWhere('replacement_part_id', $part->id)
                ->get(),
            'logs' => SourcingLog::where('part_id', $part->id)->latest('id')->limit(50)->get(),
            'requests' => SourcingRequest::where('part_id', $part->id)
                ->orWhere('part_number', $part->part_number)
                ->latest('id')
                ->limit(20)
                ->get(),
            'watchers' => $part->savedBy()->count(),
        ]);
    }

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

    public function store(Request $request): RedirectResponse
    {
        Part::create($this->validated($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Part added.']);

        return back();
    }

    public function update(Request $request, Part $part): RedirectResponse
    {
        $part->update($this->validated($request, $part));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Part updated.']);

        return back();
    }

    public function destroy(Part $part): RedirectResponse
    {
        $part->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Part removed.']);

        return back();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Part $part = null): array
    {
        $request->merge(['part_number' => strtoupper(trim((string) $request->input('part_number')))]);

        $data = $request->validate([
            'part_number' => [
                'required', 'string', 'max:120',
                Rule::unique('parts')->where('manufacturer', $request->input('manufacturer'))->ignore($part),
            ],
            'manufacturer' => ['required', 'string', 'max:120'],
            'category' => ['nullable', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:255'],
            'lifecycle_status' => ['required', 'in:active,nrnd,eol,obsolete,hard_to_find'],
        ]);

        // These columns are NOT NULL in the database.
        $data['category'] = $data['category'] ?? $part?->category ?? 'Uncategorized';
        $data['description'] = $data['description'] ?? '';

        return $data;
    }
}
