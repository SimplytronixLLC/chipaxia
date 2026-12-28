<?php

namespace App\Services\Erp;

use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\ConnectionException;
use RuntimeException;

class DolibarrClient
{
    public function status(string $entity): array
    {
        return $this->get($entity, 'status');
    }

    public function thirdParties(string $entity, int $limit = 20, int $page = 0): array
    {
        return $this->get($entity, 'thirdparties', [
            'limit' => max(1, min(100, $limit)),
            'page' => max(0, $page),
        ]);
    }

    private function get(string $entity, string $endpoint, array $query = []): array
    {
        if (!in_array($entity, ['india', 'usa'], true)) {
            throw new RuntimeException('Unknown ERP entity.');
        }

        $settings = config('erp.entities.'.$entity);
        if (!config('erp.enabled') || !($settings['enabled'] ?? false)) {
            throw new RuntimeException('ERP entity is disabled.');
        }

        $url = rtrim((string) ($settings['base_url'] ?? ''), '/');
        $key = (string) ($settings['api_key'] ?? '');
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
