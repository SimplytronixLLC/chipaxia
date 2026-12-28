<?php

namespace App\Services\Erp;

use App\Models\ErpRfqLink;
use App\Models\SourcingRequest;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

class CustomerSync
{
    public function __construct(private DolibarrClient $client, private CustomerMatch $match) {}

    public function createNew(SourcingRequest $rfq): array
    {
        if (!config('erp.enabled') || !config('erp.writes_enabled')) {
            throw new RuntimeException('ERP writes are disabled.');
        }

        return Cache::lock('erp:customer-creation', 7200)->block(3, function () use ($rfq) {
            if (ErpRfqLink::whereIn('status', ['creating_company', 'creating_contact', 'write_uncertain'])->exists()) {
                throw new RuntimeException('Unresolved ERP write intent; reconcile before creating customers.');
            }

            $existing = ErpRfqLink::where('sourcing_request_id', $rfq->id)->first();
            if ($existing) {
                return ['status' => $existing->status, 'erp_thirdparty_id' => $existing->erp_thirdparty_id, 'erp_contact_id' => $existing->erp_contact_id];
            }

            $country = $this->client->countryId((string) $rfq->country_code);
            if ($this->match->preflight($rfq)['status'] !== 'no_exact_match') {
                return ['status' => 'review'];
            }

            $link = ErpRfqLink::create([
                'sourcing_request_id' => $rfq->id,
                'status' => 'creating_company',
                'attempts' => 1,
            ]);

            try {
                $companyId = $this->client->createProspect($rfq->company, $country);
                $link->update(['erp_thirdparty_id' => $companyId, 'status' => 'creating_contact']);
                $contactId = $this->client->createContact($companyId, $rfq->contact_name, $rfq->contact_email, $rfq->contact_phone);
                $link->update(['erp_contact_id' => $contactId, 'status' => 'synced', 'synced_at' => now()]);
            } catch (\Throwable) {
                $link->update(['status' => 'write_uncertain', 'last_error_code' => 'manual_reconciliation_required']);
                throw new RuntimeException('ERP synchronization interrupted; reconcile before retrying.');
            }

            return ['status' => $link->status, 'erp_thirdparty_id' => $link->erp_thirdparty_id, 'erp_contact_id' => $link->erp_contact_id];
        });
    }
}
