<?php

namespace App\Services\Erp;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class DolibarrClient
{
    /**
     * @return array<array-key, mixed>
     */
    public function status(): array
    {
        return $this->get('status');
    }

    /**
     * @return array<array-key, mixed>
     */
    public function thirdParties(int $limit = 20, int $page = 0): array
    {
        return $this->get('thirdparties', [
            'limit' => max(1, min(100, $limit)),
            'page' => max(0, $page),
        ]);
    }

    /**
     * @return array<array-key, mixed>
     */
    public function contacts(int $limit = 20, int $page = 0): array
    {
        return $this->get('contacts', [
            'limit' => max(1, min(100, $limit)),
            'page' => max(0, $page),
        ]);
    }

    public function createProspect(string $name, int $countryId): int
    {
        if (trim($name) === '' || $countryId < 1) {
            throw new RuntimeException('Invalid prospect identity.');
        }

        $id = $this->request('POST', 'thirdparties', [
            'name' => trim($name),
            'country_id' => $countryId,
            'client' => 2,
            'fournisseur' => 0,
        ]);

        if (! is_int($id)) {
            throw new RuntimeException('Invalid ERP identifier response.');
        }

        return $id;
    }

    public function createContact(int $thirdPartyId, string $name, string $email, ?string $phone = null): int
    {
        if ($thirdPartyId < 1 || trim($name) === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Invalid contact identity.');
        }

        $id = $this->request('POST', 'contacts', [
            'socid' => $thirdPartyId,
            'lastname' => trim($name),
            'email' => trim($email),
            'phone_pro' => trim((string) $phone),
        ]);
        if (! is_int($id)) {
            throw new RuntimeException('Invalid ERP identifier response.');
        }

        return $id;
    }

    /**
     * @return array<array-key, mixed>
     */
    public function countries(): array
    {
        return $this->get('setup/dictionary/countries', ['limit' => 1000]);
    }

    public function countryId(string $code): int
    {
        $code = strtoupper(trim($code));
        if (! preg_match('/^[A-Z]{2}$/', $code)) {
            throw new RuntimeException('Invalid country code.');
        }

        $matches = [];
        foreach ($this->countries() as $row) {
            if (! is_array($row)) {
                throw new RuntimeException('Invalid ERP country dictionary.');
            }
            if (strtoupper((string) ($row['code'] ?? '')) === $code) {
                $id = $row['id'] ?? $row['rowid'] ?? null;
                if (! filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) {
                    throw new RuntimeException('Invalid ERP country identifier.');
                }
                $matches[] = (int) $id;
            }
        }

        if (count($matches) !== 1) {
            throw new RuntimeException('ERP country mapping missing or ambiguous.');
        }

        return $matches[0];
    }

    /**
     * @return array<array-key, mixed>|null
     */
    public function supplierOffer(string $uuid): ?array
    {
        if (! preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D', $uuid)) {
            throw new RuntimeException('Invalid supplier offer UUID.');
        }

        $data = $this->request('GET', $this->customPrefix().'/supplieroffers/'.$uuid);
        if (! is_array($data) && $data !== null) {
            throw new RuntimeException('Invalid ERP response type.');
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<array-key, mixed>
     */
    public function createSupplierOffer(array $payload): array
    {
        $data = $this->request('POST', $this->customPrefix().'/supplieroffers', $payload);
        if (! is_array($data)) {
            throw new RuntimeException('Invalid ERP response type.');
        }

        return $data;
    }

    /**
     * @return array<array-key, mixed>|null
     */
    public function customerQuotation(string $uuid): ?array
    {
        if (! preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D', $uuid)) {
            throw new RuntimeException('Invalid quotation UUID.');
        }

        $data = $this->request('GET', $this->customPrefix().'/customerquotations/'.$uuid);
        if (! is_array($data) && $data !== null) {
            throw new RuntimeException('Invalid ERP response type.');
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<array-key, mixed>
     */
    public function createCustomerQuotation(array $payload): array
    {
        $data = $this->request('POST', $this->customPrefix().'/customerquotations', $payload);
        if (! is_array($data)) {
            throw new RuntimeException('Invalid ERP response type.');
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<array-key, mixed>
     */
    public function validateCustomerQuotation(string $uuid, array $payload): array
    {
        if (! preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D', $uuid)
            || ($payload['quote_uuid'] ?? null) !== $uuid) {
            throw new RuntimeException('Invalid quotation identity.');
        }

        $data = $this->request('POST', $this->customPrefix().'/customerquotations/'.$uuid.'/validate', $payload);
        if (! is_array($data)) {
            throw new RuntimeException('Invalid ERP response type.');
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<array-key, mixed>
     */
    public function quotationPdf(string $uuid, array $payload): array
    {
        if (! preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D', $uuid)
            || ($payload['quote_uuid'] ?? null) !== $uuid) {
            throw new RuntimeException('Invalid quotation identity.');
        }

        $data = $this->request('POST', $this->customPrefix().'/customerquotations/'.$uuid.'/pdf', $payload);
        if (! is_array($data)) {
            throw new RuntimeException('Invalid ERP response type.');
        }

        return $data;
    }

    private function customPrefix(): string
    {
        $prefix = config('erp.custom_api_prefix', app()->environment('local', 'testing') ? 'chipaxiaapi' : 'chipaxia');
        if (! in_array($prefix, ['chipaxia', 'chipaxiaapi'], true)) {
            throw new RuntimeException('Invalid ERP custom API prefix.');
        }

        return $prefix;
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<array-key, mixed>
     */
    private function get(string $endpoint, array $query = []): array
    {
        $data = $this->request('GET', $endpoint, $query);
        if (! is_array($data)) {
            throw new RuntimeException('Invalid ERP response type.');
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<array-key, mixed>|int|null
     */
    private function request(string $method, string $endpoint, array $query = []): array|int|null
    {
        if ($method !== 'GET' && ! config('erp.writes_enabled', false)) {
            throw new RuntimeException('ERP writes are disabled.');
        }
        if (! config('erp.enabled')) {
            throw new RuntimeException('ERP integration is disabled.');
        }

        $url = rtrim((string) config('erp.base_url'), '/');
        $key = (string) config('erp.api_key');
        $parts = parse_url($url);
        if (! $parts || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment']) || trim($key) === ''
            || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true)
            || ($parts['scheme'] !== 'https' && ! app()->environment('local', 'testing'))) {
            throw new RuntimeException('ERP connection configuration is invalid.');
        }

        $started = hrtime(true);
        $httpStatus = null;
        $outcome = 'error';
        try {
            $http = Http::acceptJson()
                ->withHeaders(['DOLAPIKEY' => $key])
                ->withOptions(['allow_redirects' => false])
                ->connectTimeout((int) config('erp.connect_timeout', 5))
                ->timeout((int) config('erp.timeout', 15));
            $response = $method === 'GET'
                ? $http->get($url.'/'.$endpoint, $query)
                : $http->post($url.'/'.$endpoint, $query);
            $httpStatus = $response->status();

            if (! $response->successful()) {
                $message = $response->json('error.message');
                if ($method === 'GET' && $endpoint === 'thirdparties' && $response->status() === 404
                    && $message === 'No third parties found') {
                    $outcome = 'empty';

                    return [];
                }

                if ($method === 'GET' && str_starts_with($endpoint, $this->customPrefix().'/supplieroffers/')
                    && $response->status() === 404
                    && $message === 'Not Found: Supplier offer not found') {
                    $outcome = 'empty';

                    return null;
                }

                if ($method === 'GET' && str_starts_with($endpoint, $this->customPrefix().'/customerquotations/')
                    && $response->status() === 404 && $message === 'Not Found: Customer quotation not found') {
                    $outcome = 'empty';

                    return null;
                }

                throw new RuntimeException('ERP request failed (HTTP '.$response->status().').');
            }

            $data = $response->json();
            if ($method === 'POST' && $endpoint === $this->customPrefix().'/supplieroffers') {
                if (! is_array($data) || array_is_list($data)
                    || ! is_int($data['proposal_id'] ?? null) || $data['proposal_id'] < 1
                    || ! is_int($data['line_id'] ?? null) || $data['line_id'] < 1
                    || ($data['offer_uuid'] ?? null) !== ($query['offer_uuid'] ?? null)) {
                    throw new RuntimeException('ERP offer write response uncertain; reconcile before retrying.');
                }
                $outcome = 'success';

                return $data;
            }

            if ($method === 'POST' && $endpoint === $this->customPrefix().'/customerquotations') {
                if (! is_array($data) || array_is_list($data)
                    || ! is_int($data['proposal_id'] ?? null) || $data['proposal_id'] < 1
                    || ($data['quote_uuid'] ?? null) !== ($query['quote_uuid'] ?? null)
                    || ($data['proposal_status'] ?? null) !== 0) {
                    throw new RuntimeException('ERP quotation write response uncertain; reconcile before retrying.');
                }
                $outcome = 'success';

                return $data;
            }

            if ($method === 'POST' && str_starts_with($endpoint, $this->customPrefix().'/customerquotations/') && str_ends_with($endpoint, '/validate')) {
                if (! is_array($data) || array_is_list($data)
                    || ! is_int($data['proposal_id'] ?? null) || $data['proposal_id'] < 1
                    || ($data['quote_uuid'] ?? null) !== ($query['quote_uuid'] ?? null)
                    || ($data['proposal_status'] ?? null) !== 1) {
                    throw new RuntimeException('ERP validation response uncertain.');
                }
                $outcome = 'success';

                return $data;
            }

            if ($method === 'POST' && str_starts_with($endpoint, $this->customPrefix().'/customerquotations/') && str_ends_with($endpoint, '/pdf')) {
                if (! is_array($data) || ($data['quote_uuid'] ?? null) !== ($query['quote_uuid'] ?? null)
                    || ! is_int($data['proposal_id'] ?? null) || ! is_string($data['pdf_base64'] ?? null)
                    || strlen($data['pdf_base64']) > 13981016 || ! is_string($data['sha256'] ?? null)) {
                    throw new RuntimeException('Invalid quotation PDF response.');
                }
                $outcome = 'success';

                return $data;
            }
            if ($method === 'POST') {
                if ((! is_int($data) && ! (is_string($data) && ctype_digit($data))) || (int) $data < 1) {
                    throw new RuntimeException('ERP write response uncertain; reconcile before retrying.');
                }
                $outcome = 'success';

                return (int) $data;
            }
            if (! is_array($data) || (in_array($endpoint, ['thirdparties', 'contacts'], true) && ! array_is_list($data))) {
                throw new RuntimeException('ERP returned an invalid response.');
            }

            $outcome = 'success';

            return $data;
        } catch (ConnectionException) {
            $outcome = 'connection_error';
            throw new RuntimeException('ERP connection failed.');
        } finally {
            try {
                DB::table('erp_api_logs')->insert([
                    'operation' => $method.' '.$endpoint,
                    'outcome' => $outcome,
                    'http_status' => $httpStatus,
                    'duration_ms' => (int) round((hrtime(true) - $started) / 1000000),
                    'actor_id' => auth()->id(),
                    'created_at' => now(),
                ]);
            } catch (\Throwable) {
                Log::warning('ERP API audit record could not be saved.');
            }
        }
    }
}
