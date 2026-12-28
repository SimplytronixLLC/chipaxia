<?php

namespace App\Services\Erp;

use RuntimeException;

class ErpHealthCheck
{
    public function __construct(private DolibarrClient $client) {}

    public function check(string $entity): array
    {
        if (!in_array($entity, ['india', 'usa'], true)) {
            throw new RuntimeException('Unknown ERP entity.');
        }

        $result = [
            'entity' => $entity,
            'currency' => config('erp.entities.'.$entity.'.currency'),
            'status' => 'disabled',
            'reachable' => false,
            'read_access' => false,
            'version' => null,
            'response_ms' => null,
            'checked_at' => now()->toIso8601String(),
            'message' => 'ERP entity is disabled.',
        ];

        if (!config('erp.enabled') || !config('erp.entities.'.$entity.'.enabled')) {
            return $result;
        }

        $start = hrtime(true);

        try {
            $status = $this->client->status($entity);
            if ((int) data_get($status, 'success.code') !== 200) {
                throw new RuntimeException('Unexpected ERP status response.');
            }

            $result['reachable'] = true;
            $version = data_get($status, 'success.dolibarr_version');
            $result['version'] = is_string($version) ? $version : null;
            $this->client->thirdParties($entity, 1);
            $result['read_access'] = true;
            $result['status'] = 'connected';
            $result['message'] = 'ERP status and third-party read access verified.';
        } catch (RuntimeException $exception) {
            $result['status'] = 'error';
            $result['message'] = $result['reachable']
                ? 'ERP status is reachable but third-party read access could not be verified.'
                : 'ERP status could not be verified. Check configuration and connectivity.';
        } finally {
            $result['response_ms'] = (int) round((hrtime(true) - $start) / 1000000);
        }

        return $result;
    }

    public function all(): array
    {
        return [
            'india' => $this->check('india'),
            'usa' => $this->check('usa'),
        ];
    }
}
