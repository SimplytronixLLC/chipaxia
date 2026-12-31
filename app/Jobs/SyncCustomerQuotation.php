<?php

namespace App\Jobs;

use App\Services\Erp\CustomerQuotationSync;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;

final class SyncCustomerQuotation implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 90;

    public function __construct(public int $quotationId)
    {
        $this->onQueue('erp');
    }

    public function handle(CustomerQuotationSync $service): void
    {
        if (! config('erp.enabled') || ! config('erp.writes_enabled')) {
            return;
        }
        if (! DB::table('sales_quotations')->where('id', $this->quotationId)->where('erp_sync_status', 'pending')->exists()) {
            return;
        }
        try {
            $service->sync($this->quotationId);
        } catch (\Throwable $e) {
            DB::table('sales_quotations')->where('id', $this->quotationId)->whereIn('erp_sync_status', ['pending', 'write_uncertain'])
                ->update(['erp_sync_error' => 'Synchronization failed; inspect and reconcile before retry.', 'updated_at' => now()]);
            throw $e;
        }
    }
}
