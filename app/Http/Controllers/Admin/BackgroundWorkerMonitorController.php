<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class BackgroundWorkerMonitorController extends Controller
{
    public function index(): JsonResponse
    {
        $runs = DB::table('background_worker_runs')->orderByDesc('id')->limit(100)->get()->map(function ($run) {
            $run->result = json_decode($run->result ?? '{}', true);
            $run->heartbeat_stale = $run->status === 'running' && $run->heartbeat_at && Carbon::parse($run->heartbeat_at)->lt(now()->subMinutes(10));

            return $run;
        });
        $imports = DB::table('medhoryn_imports')->select('id', 'status', 'processed', 'accepted', 'rejected', 'total_rows', 'requirements_added', 'requirements_unmatched', 'requirements_invalid', 'requirements_duplicates', 'failure_code', 'updated_at')->orderByDesc('id')->limit(30)->get();
        $erp = DB::table('erp_rfq_sync_runs')->select('id', 'status', 'reason_code', 'started_at', 'finished_at', 'updated_at')->orderByDesc('id')->limit(30)->get();
        $discovery = DB::table('ic_discovery_progress')->selectRaw('outcome, count(*) as total')->groupBy('outcome')->pluck('total', 'outcome');

        return response()->json([
            'erp_runs' => $erp,
            'discovery_counts' => $discovery,
            'as_of' => now()->toIso8601String(),
            'runs' => $runs,
            'imports' => $imports,
            'mail_scan_counts' => DB::table('medhoryn_mail_scan_plan')->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'deferred_message_counts' => DB::table('medhoryn_deferred_messages')->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'mail_scan_progress' => DB::table('medhoryn_mail_checkpoints')->select('id', 'last_uid', 'snapshot_uid', 'completed_at', 'updated_at')->orderByDesc('updated_at')->limit(30)->get(),
            'attachment_storage' => (new \App\Services\Medhoryn\AttachmentStorageBudget)->usage(),
            'attachments' => DB::table('medhoryn_attachment_inventory')->select('id', 'status', 'bytes', 'next_row', 'pdf_page_count', 'pdf_next_page', 'attempts', 'retry_at', 'updated_at')->orderByDesc('id')->limit(30)->get(),
            'attachment_counts' => DB::table('medhoryn_attachment_inventory')->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'counts' => DB::table('background_worker_runs')->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
        ])->header('Cache-Control', 'private, no-store');
    }
}
