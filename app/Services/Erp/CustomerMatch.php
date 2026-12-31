<?php

namespace App\Services\Erp;

use App\Models\ErpRfqLink;
use App\Models\SourcingRequest;
use RuntimeException;

class CustomerMatch
{
    public function __construct(private DolibarrClient $client) {}

    /**
     * @return array<string, mixed>
     */
    public function preview(SourcingRequest $rfq): array
    {
        $name = $this->normalize($rfq->company);
        $country = strtoupper(trim((string) $rfq->country_code));
        $email = mb_strtolower(trim($rfq->contact_email));
        if ($name === '' || $country === '' || $email === '') {
            return ['status' => 'review', 'reason' => 'Missing customer identity', 'candidates' => []];
        }

        $matches = [];
        $seen = [];
        for ($page = 0; $page < 100; $page++) {
            $rows = $this->client->thirdParties(100, $page);
            foreach ($rows as $row) {
                if (! is_array($row) || ! isset($row['id'], $row['name']) || ! is_scalar($row['id']) || ! is_string($row['name'])) {
                    throw new RuntimeException('Invalid ERP customer list.');
                }
                $id = (string) $row['id'];
                if (isset($seen[$id])) {
                    throw new RuntimeException('ERP pagination returned repeated records.');
                }
                $seen[$id] = true;
                $sameName = $this->normalize($row['name']) === $name;
                $sameEmail = mb_strtolower(trim((string) ($row['email'] ?? ''))) === $email;
                if ($sameName || $sameEmail) {
                    $matches[] = [
                        'erp_id' => $id,
                        'name' => $row['name'],
                        'country_code' => (string) ($row['country_code'] ?? ''),
                        'email' => (string) ($row['email'] ?? ''),
                        'name_match' => $sameName,
                        'email_match' => $sameEmail,
                        'country_match' => strtoupper(trim((string) ($row['country_code'] ?? ''))) === $country,
                    ];
                }
            }
            if (count($rows) < 100) {
                return [
                    'status' => count($matches) === 0 ? 'no_exact_match' : 'review',
                    'reason' => count($matches) === 0 ? 'No exact company name or third-party email match' : 'Verify company identity before linking',
                    'candidates' => $matches,
                    'scanned' => count($seen),
                ];
            }
        }

        return ['status' => 'review', 'reason' => 'Scan limit reached; results incomplete', 'candidates' => $matches, 'scanned' => count($seen)];
    }

    /**
     * @return array<string, mixed>
     */
    public function preflight(SourcingRequest $rfq): array
    {
        $company = $this->preview($rfq);
        $email = mb_strtolower(trim($rfq->contact_email));
        $seen = [];
        $matches = [];
        $complete = false;

        for ($page = 0; $page < 100; $page++) {
            $rows = $this->client->contacts(100, $page);
            foreach ($rows as $row) {
                if (! is_array($row) || ! isset($row['id']) || ! is_scalar($row['id'])) {
                    throw new RuntimeException('Invalid ERP contact list.');
                }
                $id = (string) $row['id'];
                if (isset($seen[$id])) {
                    throw new RuntimeException('ERP contact pagination returned repeated records.');
                }
                $seen[$id] = true;
                if ($email !== '' && mb_strtolower(trim((string) ($row['email'] ?? ''))) === $email) {
                    $matches[] = ['erp_contact_id' => $id, 'erp_thirdparty_id' => $row['socid'] ?? null, 'name' => trim((string) ($row['firstname'] ?? '').' '.(string) ($row['lastname'] ?? '')), 'email' => (string) ($row['email'] ?? '')];
                }
            }
            if (count($rows) < 100) {
                $complete = true;
                break;
            }
        }

        $linked = ErpRfqLink::whereHas('sourcingRequest', function ($query) use ($rfq) {
            $query->whereRaw('LOWER(contact_email) = ?', [mb_strtolower(trim($rfq->contact_email))])
                ->orWhereRaw('LOWER(company) = ?', [mb_strtolower(trim($rfq->company))]);
        })->get(['sourcing_request_id', 'erp_thirdparty_id', 'erp_contact_id', 'status']);

        return [
            'status' => $company['status'] === 'no_exact_match' && $complete && ! $matches && $linked->isEmpty()
                ? 'no_exact_match' : 'review',
            'company' => $company,
            'contact_candidates' => $matches,
            'contacts_scanned' => count($seen),
            'contact_scan_complete' => $complete,
            'local_links' => $linked->toArray(),
        ];
    }

    private function normalize(string $name): string
    {
        return mb_strtolower(trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', $name) ?? ''));
    }
}
