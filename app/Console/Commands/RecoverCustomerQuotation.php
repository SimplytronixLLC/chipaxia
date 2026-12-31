<?php

namespace App\Console\Commands;

use App\Services\Erp\CustomerQuotationSync;
use App\Services\Erp\DolibarrClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class RecoverCustomerQuotation extends Command
{
    protected $signature = 'erp:recover-quotation {id} {--confirm : Authorize a single retry after verified remote absence}';

    protected $description = 'Recover one uncertain quotation while all workers are stopped';

    public function handle(DolibarrClient $client, CustomerQuotationSync $sync): int
    {
        if (! $this->option('confirm') || ! config('erp.enabled') || config('erp.writes_enabled') || config('erp.quotation_email_enabled')) {
            $this->error('Requires --confirm, ERP enabled, writes and emails disabled, and all workers stopped.');

            return self::FAILURE;
        }
        $id = (int) $this->argument('id');
        $q = DB::table('sales_quotations')->where('id', $id)->first();
        if (! $q || $q->status !== 'draft' || $q->erp_sync_status !== 'write_uncertain' || $q->erp_proposal_id !== null || ! $q->external_key || ! $q->erp_payload || ! $q->tax_confirmed_at) {
            $this->error('Quotation is not eligible for recovery.');

            return self::FAILURE;
        }
        try {
            $payload = json_decode($q->erp_payload, true, 512, JSON_THROW_ON_ERROR);
            if (($payload['quote_uuid'] ?? null) !== $q->external_key || ($payload['valid_until'] ?? '') < now()->format('Y-m-d')) {
                throw new \RuntimeException('Invalid or expired frozen payload.');
            }
            if ($client->customerQuotation($q->external_key) !== null) {
                $sync->sync($id, false);
                $this->info('Existing remote quotation reconciled without writing.');

                return self::SUCCESS;
            }
            DB::transaction(function () use ($q, $id) {
                $changed = DB::table('sales_quotations')->where('id', $id)->where('status', 'draft')
                    ->where('erp_sync_status', 'write_uncertain')->whereNull('erp_proposal_id')
                    ->where('external_key', $q->external_key)->where('erp_payload', $q->erp_payload)
                    ->update(['erp_sync_status' => 'pending', 'updated_at' => now()]);
                if ($changed !== 1) {
                    throw new \RuntimeException('Quotation changed.');
                }
                DB::table('sales_quotation_events')->insert([
                    'sales_quotation_id' => $id, 'actor_id' => null, 'event' => 'erp_recovery_authorized',
                    'details' => json_encode(['uuid' => $q->external_key, 'remote_absent' => true, 'source' => 'console'], JSON_THROW_ON_ERROR), 'created_at' => now(),
                ]);
            });
            config(['erp.writes_enabled' => true]);
            try {
                $sync->sync($id);
            } finally {
                config(['erp.writes_enabled' => false]);
                DB::table('sales_quotations')->where('id', $id)->where('erp_sync_status', 'pending')
                    ->update(['erp_sync_status' => 'write_uncertain', 'erp_sync_error' => 'Recovery incomplete; reconcile before retry.', 'updated_at' => now()]);
            }
            $this->info('Quotation recovered and verified.');

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('Recovery failed; inspect and reconcile before retry. '.get_class($e));

            return self::FAILURE;
        }
    }
}
