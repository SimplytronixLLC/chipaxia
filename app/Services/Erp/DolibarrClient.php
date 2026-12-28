<?php

namespace App\Services\Erp;

use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\ConnectionException;
use RuntimeException;

class DolibarrClient
{
    public function status(): array
    {
        return $this->get('status');
    }

    public function thirdParties(int $limit = 20, int $page = 0): array
    {
        return $this->get('thirdparties', [
            'limit' => max(1, min(100, $limit)),
            'page' => max(0, $page),
        ]);
    }

    private function get(string $endpoint, array $query = []): array
    {
        if (!config('erp.enabled')) {
            throw new RuntimeException('ERP integration is disabled.');
        }

        $url = rtrim((string) config('erp.base_url'), '/');
        $key = (string) config('erp.api_key');
        $parts = parse_url($url);
        if (!$parts || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment']) || trim($key) === ''
            || !in_array($parts['scheme'] ?? '', ['http', 'https'], true)
            || (($parts['scheme'] ?? '') !== 'https' && !app()->environment('local', 'testing'))) {
            throw new RuntimeException('ERP connection configuration is invalid.');
        }

        try {
            $response = Http::acceptJson()
                ->withHeaders(['DOLAPIKEY' => $key])
                ->withOptions(['allow_redirects' => false])
                ->connectTimeout((int) config('erp.connect_timeout', 5))
                ->timeout((int) config('erp.timeout', 15))
                ->get($url.'/'.$endpoint, $query);
        } catch (ConnectionException) {
            throw new RuntimeException('ERP connection failed.');
        }

        if (!$response->successful()) {
            $message = $response->json('error.message');
            if ($endpoint === 'thirdparties' && $response->status() === 404
                && $message === 'No third parties found') {
                return [];
            }

            throw new RuntimeException('ERP request failed (HTTP '.$response->status().').');
        }

        $data = $response->json();
        if (!is_array($data)) {
            throw new RuntimeException('ERP returned an invalid response.');
        }

        return $data;
    }
}
