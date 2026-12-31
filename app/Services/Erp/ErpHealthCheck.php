<?php

namespace App\Services\Erp;

use RuntimeException;

class ErpHealthCheck
{
    public function __construct(private DolibarrClient $client) {}

    /**
     * @return array<string, mixed>
     */
    public function check(): array
    {
        $result = [
            'currency' => config('erp.base_currency'),
            'status' => 'disabled',
            'reachable' => false,
            'read_access' => false,
            'version' => null,
            'response_ms' => null,
            'checked_at' => now()->toIso8601String(),
            'message' => 'ERP integration is disabled.',
        ];

        if (! config('erp.enabled')) {
            return $result;
        }

        $start = hrtime(true);

        try {
            $status = $this->client->status();
            if ((int) data_get($status, 'success.code') !== 200) {
                throw new RuntimeException('Unexpected ERP status response.');
            }

            $result['reachable'] = true;
            $version = data_get($status, 'success.dolibarr_version');
            $result['version'] = is_string($version) ? $version : null;
            $this->client->thirdParties(1);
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
}
