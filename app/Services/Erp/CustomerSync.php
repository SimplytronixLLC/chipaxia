<?php

namespace App\Services\Erp;

use App\Models\ErpRfqLink;
use App\Models\SourcingRequest;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

class CustomerSync
{
    public function __construct(private DolibarrClient $client, private CustomerMatch $match) {}

    // Internal operator-only entry point. Do not expose to public RFQ routes.
    /** @return array<string, mixed> */
    public function approveNewContact(SourcingRequest $rfq, int $approvedCompanyId): array
    {
        if (! config('erp.enabled') || ! config('erp.writes_enabled')) {
            throw new RuntimeException('ERP writes are disabled.');
        }

        return Cache::lock('erp:customer-creation', 7200)->block(3, function () use ($rfq, $approvedCompanyId) {
            if (ErpRfqLink::whereIn('status', ['creating_company', 'creating_contact', 'write_uncertain'])->exists()) {
                throw new RuntimeException('Unresolved ERP write intent; reconcile before creating contacts.');
            }
            if (ErpRfqLink::where('sourcing_request_id', $rfq->id)->exists()) {
                throw new RuntimeException('RFQ already has an ERP mapping.');
            }

            $screen = $this->match->preflight($rfq);
            $companies = $screen['company']['candidates'] ?? [];
            $company = $companies[0] ?? [];
            if ($approvedCompanyId < 1 || count($companies) !== 1
                || ($screen['company']['reason'] ?? '') !== 'Verify company identity before linking'
                || ! ($company['name_match'] ?? false) || ! ($company['country_match'] ?? false)
                || (int) ($company['erp_id'] ?? 0) !== $approvedCompanyId
                || ! ($screen['contact_scan_complete'] ?? false)
                || ! empty($screen['contact_candidates'])) {
                throw new RuntimeException('Contact approval no longer matches ERP screening.');
            }
            foreach ($screen['local_links'] as $candidate) {
                if ($candidate['status'] !== 'synced' || (int) $candidate['erp_thirdparty_id'] !== $approvedCompanyId) {
                    throw new RuntimeException('Conflicting local ERP mapping.');
                }
            }

            $link = ErpRfqLink::create([
                'sourcing_request_id' => $rfq->id,
                'erp_thirdparty_id' => $approvedCompanyId,
                'status' => 'creating_contact',
                'attempts' => 1,
            ]);
            try {
                $contactId = $this->client->createContact($approvedCompanyId, $rfq->contact_name, $rfq->contact_email, $rfq->contact_phone);
                $link->update(['erp_contact_id' => $contactId, 'status' => 'synced', 'synced_at' => now()]);
            } catch (\Throwable) {
                $link->update(['status' => 'write_uncertain', 'last_error_code' => 'manual_reconciliation_required']);
                throw new RuntimeException('ERP contact creation interrupted; reconcile before retrying.');
            }

            return ['status' => $link->status, 'erp_thirdparty_id' => $link->erp_thirdparty_id, 'erp_contact_id' => $link->erp_contact_id];
        });
    }

    /** @return array<string, mixed> */
    public function createNew(SourcingRequest $rfq): array
    {
        if (! config('erp.enabled') || ! config('erp.writes_enabled')) {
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
            $screen = $this->match->preflight($rfq);
            if ($screen['status'] !== 'no_exact_match') {
                $companies = $screen['company']['candidates'] ?? [];
                $contacts = $screen['contact_candidates'] ?? [];
                $company = $companies[0] ?? [];
                $contact = $contacts[0] ?? [];
                // New contacts require explicit company approval, not just a public RFQ name.
                if (count($companies) === 1 && count($contacts) === 0
                    && ($screen['contact_scan_complete'] ?? false)
                    && ($screen['company']['reason'] ?? '') === 'Verify company identity before linking'
                    && ($company['name_match'] ?? false) && ($company['country_match'] ?? false)) {
                    return ['status' => 'review', 'reason' => 'new_contact_requires_company_approval', 'candidate_company_id' => (int) $company['erp_id']];
                }
                if (count($companies) !== 1 || count($contacts) !== 1
                    || ! ($screen['contact_scan_complete'] ?? false)
                    || ($screen['company']['reason'] ?? '') !== 'Verify company identity before linking'
                    || ! ($company['name_match'] ?? false) || ! ($company['country_match'] ?? false)
                    || (int) ($company['erp_id'] ?? 0) < 1
                    || (int) ($contact['erp_contact_id'] ?? 0) < 1
                    || (string) $company['erp_id'] !== (string) ($contact['erp_thirdparty_id'] ?? '')) {
                    return ['status' => 'review'];
                }

                $trusted = false;
                foreach ($screen['local_links'] as $candidate) {
                    if ($candidate['status'] !== 'synced'
                        || (int) $candidate['erp_thirdparty_id'] !== (int) $company['erp_id']) {
                        return ['status' => 'review'];
                    }
                    $previous = SourcingRequest::find((int) $candidate['sourcing_request_id']);
                    if (! $previous || strtoupper((string) $previous->country_code) !== strtoupper((string) $rfq->country_code)) {
                        return ['status' => 'review'];
                    }
                    $sameEmail = mb_strtolower(trim($previous->contact_email)) === mb_strtolower(trim($rfq->contact_email));
                    $sameContact = (int) $candidate['erp_contact_id'] === (int) $contact['erp_contact_id'];
                    if ($sameEmail !== $sameContact) {
                        return ['status' => 'review'];
                    }
                    if ($sameEmail) {
                        $trusted = true;
                    }
                }
                if (! $trusted) {
                    return ['status' => 'review'];
                }

                $link = ErpRfqLink::create([
                    'sourcing_request_id' => $rfq->id,
                    'erp_thirdparty_id' => (int) $company['erp_id'],
                    'erp_contact_id' => (int) $contact['erp_contact_id'],
                    'status' => 'synced',
                    'attempts' => 1,
                    'synced_at' => now(),
                ]);

                return ['status' => $link->status, 'erp_thirdparty_id' => $link->erp_thirdparty_id, 'erp_contact_id' => $link->erp_contact_id];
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
