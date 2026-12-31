<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

final class BackgroundWorkerMonitorController extends Controller
{
    public function index(): JsonResponse
    {
        $runs = DB::table('background_worker_runs')->orderByDesc('id')->limit(100)->get()->map(function ($run) {
            $run->result = json_decode($run->result ?? '{}',true);
            $run->heartbeat_stale = $run->status === 'running' && $run->heartbeat_at && \Illuminate\Support\Carbon::parse($run->heartbeat_at)->lt(now()->subMinutes(10));
            return $run;
        });
        $imports = DB::table('medhoryn_imports')->select('id','status','processed','accepted','rejected','total_rows','requirements_added','requirements_unmatched','requirements_invalid','requirements_duplicates','failure_code','updated_at')->orderByDesc('id')->limit(30)->get();
        return response()->json([
            'as_of'=>now()->toIso8601String(),
            'runs'=>$runs,
            'imports'=>$imports,
            'counts'=>DB::table('background_worker_runs')->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total','status'),
        ])->header('Cache-Control','private, no-store');
    }
}
