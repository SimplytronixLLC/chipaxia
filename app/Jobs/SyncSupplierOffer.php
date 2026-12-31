<?php

namespace App\Jobs;

use App\Services\Erp\SupplierOfferSyncService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Throwable;

class SyncSupplierOffer implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 90;

    public function __construct(public int $offerId)
    {
        $this->onQueue('erp');
    }

    public function handle(SupplierOfferSyncService $service): void
    {
        if (! config('erp.enabled') || ! config('erp.writes_enabled')) {
            return;
        }

        $offer = DB::table('supplier_offer_records')->where('id', $this->offerId)->first();
        if (! $offer || $offer->sync_status !== 'pending') {
            return;
        }

        try {
            $service->sync($this->offerId);
        } catch (Throwable $e) {
            DB::table('supplier_offer_records')->where('id', $this->offerId)
                ->where('sync_status', 'pending')
                ->update(['sync_error' => 'ERP synchronization failed before confirmed creation; review before retry.', 'updated_at' => now()]);
            throw $e;
        }
    }
}
