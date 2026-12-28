<?php

namespace App\Jobs;

use App\Models\SourcingRequest;
use App\Services\Erp\CustomerSync;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class SyncRfqToErp implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;
    public int $timeout = 180;
    public bool $failOnTimeout = true;

    public function __construct(public int $rfqId)
    {
        $this->onConnection('database');
        $this->onQueue('erp');
    }

    public function handle(CustomerSync $sync): void
    {
        if (!config('erp.enabled') || !config('erp.writes_enabled')) {
            Log::info('ERP RFQ job skipped: writes disabled.', ['rfq_id' => $this->rfqId]);
            return;
        }

        $rfq = SourcingRequest::findOrFail($this->rfqId);
        $result = $sync->createNew($rfq);

        Log::info('ERP RFQ job completed.', [
            'rfq_id' => $this->rfqId,
            'status' => $result['status'],
        ]);
    }
}
