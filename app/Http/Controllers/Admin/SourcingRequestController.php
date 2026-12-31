<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SourcingRequest;
use App\Services\MarketCheckContextService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SourcingRequestController extends Controller
{
    public function index(Request $request, MarketCheckContextService $marketContext): Response
    {
        $status = trim((string) $request->string('status'));
        $search = trim((string) $request->string('search'));

        $rfqs = SourcingRequest::query()
            ->with(['part:id,part_number,manufacturer,lifecycle_status'])
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('part_number', 'like', "%{$search}%")
                        ->orWhereHas('part', fn ($p) => $p->where('part_number', 'like', "%{$search}%"));
                });
            })
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        $partIds = collect($rfqs->items())->pluck('part_id');
        $context = $marketContext->forPartIds($partIds);

        return Inertia::render('Admin/Rfqs/Index', [
            'rfqs' => $rfqs,
            'filters' => [
                'status' => $status,
                'search' => $search,
            ],
            'recentLogsByPart' => $context['recentLogsByPart'],
            'alternatesByPart' => $context['alternatesByPart'],
        ]);
    }

    public function update(Request $request, SourcingRequest $rfq): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(['open', 'sourcing', 'quoted', 'fulfilled', 'cancelled'])],
        ]);

        $rfq->update([
            'status' => $validated['status'],
        ]);

        return back();
    }
}
