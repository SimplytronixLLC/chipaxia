<?php

namespace App\Services\Erp;

use App\Models\SourcingRequest;
use RuntimeException;

class CustomerMatch
{
    public function __construct(private DolibarrClient $client) {}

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
                if (!is_array($row) || !isset($row['id'], $row['name']) || !is_scalar($row['id']) || !is_string($row['name'])) {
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

    private function normalize(string $name): string
    {
        return mb_strtolower(trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', $name) ?? ''));
    }
}
