<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Erp\ErpHealthCheck;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ErpController extends Controller
{
    public function index(ErpHealthCheck $health): Response
    {
        return Inertia::render('Admin/Erp/Index', [
            'health' => $health->check(),
            'erp_url' => $this->erpUrl(),
            'writes_enabled' => (bool) config('erp.writes_enabled'),
            'sync_counts' => fn () => DB::table('erp_rfq_sync_runs')->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'mapping_count' => fn () => DB::table('erp_rfq_links')->where('status', 'synced')->count(),
            'sync_runs' => fn () => DB::table('erp_rfq_sync_runs as runs')
                ->join('sourcing_requests as rfq', 'rfq.id', '=', 'runs.sourcing_request_id')
                ->leftJoin('erp_rfq_links as links', 'links.sourcing_request_id', '=', 'rfq.id')
                ->orderByDesc('runs.id')->limit(100)
                ->get(['runs.id', 'runs.sourcing_request_id', 'runs.status', 'runs.reason_code', 'runs.candidate_company_id', 'runs.created_at', 'runs.finished_at', 'rfq.reference', 'rfq.company', 'links.erp_thirdparty_id', 'links.erp_contact_id']),
            'activity' => fn () => DB::table('erp_api_logs')->latest('id')->limit(100)->get(['id', 'operation', 'outcome', 'http_status', 'duration_ms', 'actor_id', 'created_at']),
        ]);
    }
    private function erpUrl(): ?string
    {
        $url = rtrim((string) config('erp.base_url'), '/');
        $parts = parse_url($url);

        if (!$parts || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment'])
            || !in_array($parts['scheme'] ?? '', ['http', 'https'], true)
            || (($parts['scheme'] ?? '') !== 'https' && !app()->environment('local', 'testing'))
            || !str_ends_with($url, '/api/index.php')) {
            return null;
        }

        return substr($url, 0, -strlen('/api/index.php')).'/';
    }
}
