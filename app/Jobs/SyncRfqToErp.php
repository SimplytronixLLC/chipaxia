<?php

namespace App\Jobs;

use App\Models\SourcingRequest;
use App\Services\Erp\CustomerSync;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

class SyncRfqToErp implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 180;

    public bool $failOnTimeout = true;

    public function __construct(public int $rfqId, public ?int $runId = null)
    {
        $this->onConnection('database');
        $this->onQueue('erp');
    }

    public function handle(CustomerSync $sync): void
    {
        if ($this->runId === null) {
            $this->runId = DB::table('erp_rfq_sync_runs')->insertGetId([
                'sourcing_request_id' => $this->rfqId,
                'status' => 'queued',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $claimed = DB::table('erp_rfq_sync_runs')
            ->where('id', $this->runId)
            ->where('sourcing_request_id', $this->rfqId)
            ->where('status', 'queued')
            ->update(['status' => 'processing', 'started_at' => now(), 'updated_at' => now()]);

        if ($claimed !== 1) {
            return;
        }

        try {
            if (! config('erp.enabled') || ! config('erp.writes_enabled')) {
                $this->finish('skipped', 'writes_disabled');

                return;
            }

            $result = $sync->createNew(SourcingRequest::findOrFail($this->rfqId));
            $status = $result['status'];
            $this->finish(
                in_array($status, ['synced', 'review'], true) ? $status : 'review',
                $result['reason'] ?? ($status === 'synced' ? null : 'manual_review_required'),
                $result['candidate_company_id'] ?? null
            );
        } catch (Throwable $e) {
            $this->finish('failed', 'sync_failed_check_mapping');
            throw $e;
        }
    }

    private function finish(string $status, ?string $reason = null, ?int $companyId = null): void
    {
        DB::table('erp_rfq_sync_runs')->where('id', $this->runId)
            ->where('sourcing_request_id', $this->rfqId)
            ->where('status', 'processing')
            ->update([
                'status' => $status,
                'reason_code' => $reason,
                'candidate_company_id' => $companyId,
                'finished_at' => now(),
                'updated_at' => now(),
            ]);
    }

    public function failed(?Throwable $exception): void
    {
        if ($this->runId !== null) {
            DB::table('erp_rfq_sync_runs')->where('id', $this->runId)
                ->where('sourcing_request_id', $this->rfqId)
                ->whereIn('status', ['queued', 'processing'])
                ->update([
                    'status' => 'failed',
                    'reason_code' => 'job_failed_check_mapping',
                    'finished_at' => now(),
                    'updated_at' => now(),
                ]);
        }
    }
}
