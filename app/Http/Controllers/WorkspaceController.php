<?php

namespace App\Http\Controllers;

use App\Models\Part;
use App\Models\Replacement;
use App\Models\SourcingRequest;
use App\Models\StockOffer;
use App\Support\ChipaxiaPresenter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class WorkspaceController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        $requests = SourcingRequest::query()
            ->where(fn ($q) => $q->where('user_id', $user->id)->orWhere('contact_email', $user->email))
            ->with('quotes')
            ->latest('id')
            ->get();

        $savedParts = $user->savedParts()
            ->with(['activeStockOffers', 'originalReplacements.replacementPart', 'savedBy'])
            ->get();

        $savedIds = $savedParts->pluck('id')->all();

        $recentLots = StockOffer::active()->verified()
            ->with('part')
            ->latest('id')
            ->take(4)
            ->get()
            ->map(fn (StockOffer $o) => ChipaxiaPresenter::offer($o))
            ->all();

        $dropInAlerts = Replacement::query()
            ->where('confidence', 'verified')
            ->with(['originalPart.activeStockOffers', 'replacementPart.activeStockOffers'])
            ->whereHas('originalPart', fn ($q) => $q->whereIn('lifecycle_status', ['eol', 'obsolete', 'nrnd']))
            ->latest('verified_at')
            ->take(4)
            ->get()
            ->map(fn (Replacement $r) => ChipaxiaPresenter::replacement($r))
            ->all();

        return Inertia::render('Dashboard', [
            'stats' => [
                'open_requests' => $requests->whereIn('status', ['open', 'sourcing', 'quoted'])->count(),
                'quotes_received' => $requests->sum(fn ($r) => $r->quotes->count()),
                'saved_parts' => $savedParts->count(),
                'verified_lots' => StockOffer::active()->verified()->count(),
            ],
            'requests' => $requests->take(6)
                ->map(fn (SourcingRequest $r) => ChipaxiaPresenter::sourcingRequest($r))
                ->all(),
            'saved_parts' => $savedParts->map(fn (Part $p) => ChipaxiaPresenter::part($p, $user->id))->all(),
            'recent_lots' => $recentLots,
            'drop_in_alerts' => $dropInAlerts,
            'saved_ids' => $savedIds,
        ]);
    }
}
