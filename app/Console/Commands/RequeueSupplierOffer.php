<?php

namespace App\Console\Commands;

use App\Jobs\SyncSupplierOffer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

class RequeueSupplierOffer extends Command
{
    protected $signature = 'erp:requeue-supplier-offer {id : Pending supplier offer ID} {--confirm : Confirm workers are stopped}';

    protected $description = 'Requeue one pending supplier offer without resetting uncertain writes';

    public function handle(): int
    {
        if (! $this->option('confirm') || ! config('erp.enabled') || config('erp.writes_enabled')) {
            $this->error('Stop ERP workers, disable remote writes and supply --confirm.');

            return self::FAILURE;
        }
        $connection = config('queue.connections.database.connection') ?: config('database.default');
        if ($connection !== DB::connection()->getName()
            || config('queue.connections.database.driver') !== 'database') {
            $this->error('Queue must share the application database.');

            return self::FAILURE;
        }

        return DB::transaction(function () {
            $offer = DB::table('supplier_offer_records')->where('id', $this->argument('id'))->lockForUpdate()->first();
            if (! $offer || $offer->sync_status !== 'pending' || $offer->erp_proposal_id !== null) {
                $this->error('Only pending offers without an ERP proposal can be requeued.');

                return self::FAILURE;
            }
            if (DB::table(config('queue.connections.database.table', 'jobs'))->where('queue', 'erp')->exists()) {
                $this->error('ERP queue is not empty. Review existing jobs first.');

                return self::FAILURE;
            }
            Queue::connection('database')->push(
                (new SyncSupplierOffer((int) $offer->id))->beforeCommit(), '', 'erp'
            );
            $this->info('Pending supplier offer queued. No remote write performed.');

            return self::SUCCESS;
        });
    }
}
