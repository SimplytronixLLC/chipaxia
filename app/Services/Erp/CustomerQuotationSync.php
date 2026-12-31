<?php

namespace App\Services\Erp;

use Illuminate\Support\Facades\DB;
use RuntimeException;

final class CustomerQuotationSync
{
    public function __construct(private DolibarrClient $client) {}

    public function sync(int $id, bool $allowCreate = true): void
    {
        $q = DB::table('sales_quotations')->where('id', $id)->first();
        if (! $q || ! $q->external_key || ! $q->erp_payload || ! $q->tax_confirmed_at || $q->status !== 'draft') {
            throw new RuntimeException('Quotation is not ready for synchronization.');
        }
        $payload = json_decode($q->erp_payload, true, 512, JSON_THROW_ON_ERROR);
        $saved = $this->client->customerQuotation($q->external_key);
        if ($saved === null) {
            if (! $allowCreate || ! config('erp.writes_enabled') || $q->erp_sync_status !== 'pending') {
                throw new RuntimeException('Remote quotation missing; operator review required.');
            }
            $changed = DB::table('sales_quotations')->where('id', $id)
                ->where('erp_sync_status', 'pending')->whereNull('erp_proposal_id')
                ->update(['erp_sync_status' => 'write_uncertain', 'erp_sync_error' => 'Remote write started; reconcile before retry.', 'updated_at' => now()]);
            if ($changed !== 1) {
                throw new RuntimeException('Quotation already being processed.');
            }
            $this->client->createCustomerQuotation($payload);
            $saved = $this->client->customerQuotation($q->external_key);
        }
        if (! $saved || ! is_int($saved['proposal_id'] ?? null) || $saved['proposal_id'] < 1) {
            throw new RuntimeException('Remote quotation not verified.');
        }
        require_once base_path('integrations/dolibarr/CustomerQuotationVerifier.php');
        \CustomerQuotationVerifier::verify($payload, $saved, $saved['proposal_id']);
        DB::transaction(function () use ($id, $q, $saved) {
            $current = DB::table('sales_quotations')->where('id', $id)->lockForUpdate()->first();
            if (! $current || $current->external_key !== $q->external_key || $current->erp_payload !== $q->erp_payload
                || $current->status !== 'draft' || ($current->erp_proposal_id !== null && (int) $current->erp_proposal_id !== $saved['proposal_id'])) {
                throw new RuntimeException('Local quotation changed during synchronization.');
            }
            DB::table('sales_quotations')->where('id', $id)->update([
                'erp_proposal_id' => $saved['proposal_id'], 'erp_reference' => $saved['proposal_reference'],
                'erp_sync_status' => 'synced', 'erp_sync_error' => null, 'erp_synced_at' => now(), 'updated_at' => now(),
            ]);
        });
    }
}
