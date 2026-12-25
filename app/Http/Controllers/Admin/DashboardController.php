<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Part;
use App\Models\Replacement;
use App\Models\SourcingRequest;
use App\Models\StockOffer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use App\Models\HarvestLog;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(): Response
    {
        $discovery = Cache::remember('admin:ic-discovery-summary:v1', 60, function () {
            $candidates = DB::table('alternate_candidates')->where('status', 'candidate')
                ->where('discovery_method', 'catalog_similarity_v4')->where('score', '>=', 85);
            return [
                'candidate_pairs' => (clone $candidates)->count(),
                'matched_originals' => (clone $candidates)->distinct()->count('original_part_id'),
                'processed_originals' => DB::table('ic_discovery_progress')->distinct()->count('part_id'),
                'progress' => DB::table('ic_discovery_progress')->select('rules_version', 'outcome', DB::raw('count(*) as total'))->groupBy('rules_version', 'outcome')->orderBy('rules_version')->orderBy('outcome')->get(),
                'inventory' => DB::table('distributor_inventory')->select('provider', DB::raw('count(*) as total'))
                    ->selectRaw('sum(case when checked_at >= ? and checked_at <= ? then 1 else 0 end) as fresh', [now()->subDay(), now()])
                    ->groupBy('provider')->get(),
                'as_of' => now()->toDateTimeString(),
            ];
        });
        $discovery['mouser_calls'] = HarvestLog::callsToday();
        $discovery['mouser_limit'] = (int) config('harvest.daily_calls');
        $discovery['digikey_calls'] = (int) Cache::get('digikey:calls:'.now()->toDateString(), 0);
        $discovery['digikey_limit'] = (int) config('harvest.digikey.daily_calls');
        return Inertia::render('Admin/Dashboard', [
            'discovery' => $discovery,
            'expansion' => [
                'enabled' => (bool) config('harvest.catalog_expansion.enabled'),
                'admitted_today' => (int) Cache::get('catalog-expansion:daily:'.now()->toDateString(), 0),
                'daily_limit' => (int) config('harvest.catalog_expansion.daily_requests'),
                'outcomes' => DB::table('catalog_expansion_requests')->where('created_at', '>=', now()->subDays(30))->select('outcome', DB::raw('count(*) as total'))->groupBy('outcome')->get(),
                'top_mpns' => DB::table('catalog_expansion_requests')->where('created_at', '>=', now()->subDays(30))->select('mpn', DB::raw('count(*) as total'))->groupBy('mpn')->orderByDesc('total')->orderBy('mpn')->limit(20)->get(),
            ],
            'stats' => [
                'tracked_parts' => Part::count(),
                'verified_lots' => StockOffer::active()->verified()->count(),
                'verified_replacements' => Replacement::count(),
                'open_rfqs' => SourcingRequest::where('status', 'open')->count(),
            ],
            'recent_rfqs' => SourcingRequest::latest()
                ->take(8)
                ->get(['id', 'part_number as mpn', 'manufacturer', 'quantity', 'target_price', 'status', 'created_at']),
            'recent_lots' => StockOffer::with('part:id,part_number,manufacturer')
                ->latest()
                ->take(6)
                ->get(),
        ]);
    }
}