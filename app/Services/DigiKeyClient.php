<?php

namespace App\Services;

use App\Models\PartCandidate;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/** Uses configured credentials within a shared daily limit. */
class DigiKeyClient
{
    private const URL = 'https://api.digikey.com';

    /** @return bool Whether specs were found for exactly this part. */
    public function lookup(PartCandidate $candidate, int $reserve = 0): bool
    {
        return Cache::lock('digikey:call', 90)->block(5, function () use ($candidate, $reserve) {
            $pairs = array_merge([[
                'id'=>config('harvest.digikey.client_id'),
                'secret'=>config('harvest.digikey.client_secret'),
            ]], config('harvest.digikey.credentials', []));
            $pairs = collect($pairs)->filter(fn ($p) => filled($p['id']) && filled($p['secret']))->unique('id')->values();
            if ($pairs->isEmpty()) throw new RuntimeException('CA API keys are not set.');
            $index = (int) Cache::get('digikey:credential_cursor', 0) % $pairs->count();
            $pair = $pairs[$index];
            Cache::put('digikey:credential_cursor', ($index + 1) % $pairs->count(), now()->addDays(2));
            return $this->lookupLocked($candidate, $pair['id'], $pair['secret'], $reserve);
        });
    }

    private function lookupLocked(PartCandidate $candidate, string $id, string $secret, int $reserve): bool
    {
        $counter = 'digikey:calls:'.now()->toDateString();
        Cache::add($counter, 0, now()->addDays(2));

        if ((int) Cache::get($counter) >= max(0, (int) config('harvest.digikey.daily_calls') - max(0, $reserve))) {
            throw new RuntimeException('Today\'s CA limit is used up.');
        }

        try {
            $token = Cache::remember('digikey:token:'.hash('sha256', $id), now()->addMinutes(8), fn () => Http::asForm()->timeout(30)
                ->post(self::URL.'/v1/oauth2/token', [
                    'client_id' => $id,
                    'client_secret' => $secret,
                    'grant_type' => 'client_credentials',
                ])->throw()->json('access_token'));

            Cache::increment($counter);
            $credentialCounter = 'digikey:credential:calls:'.hash('sha256', $id).':'.now()->toDateString();
            Cache::add($credentialCounter, 0, now()->addDays(2));
            Cache::increment($credentialCounter);

            $products = Http::withToken($token)
                ->withHeaders(['X-DIGIKEY-Client-Id' => $id])
                ->timeout(30)
                ->post(self::URL.'/products/v4/search/keyword', ['Keywords' => $candidate->part_number, 'Limit' => 10])
                ->throw()
                ->json('Products') ?? [];
        } catch (Throwable $e) {
            report($e);

            throw new RuntimeException('CA did not answer. Check the log.');
        }

        $maker = PartHarvester::makerKey($candidate->manufacturer);

        // A near match may be a different chip, so only the exact part counts.
        $product = collect($products)->first(fn (array $p) => strcasecmp((string) ($p['ManufacturerProductNumber'] ?? ''), $candidate->part_number) === 0
            && PartHarvester::makerKey((string) ($p['Manufacturer']['Name'] ?? '')) === $maker);

        $specs = collect($product['Parameters'] ?? [])
            ->filter(fn (array $p) => ! in_array(trim((string) ($p['ValueText'] ?? '')), ['', '-'], true)
                && ! preg_match('/packaging/i', (string) ($p['ParameterText'] ?? '')))
            ->mapWithKeys(fn (array $p) => [(string) $p['ParameterText'] => (string) $p['ValueText']])
            ->all();

        $raw = json_decode($candidate->raw_data, true) ?: [];
        $raw['DigiKey'] = ['specs' => $specs, 'url' => $product['ProductUrl'] ?? null, 'fetched_at' => now()->toIso8601String()];
        $candidate->update(['raw_data' => json_encode($raw, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)]);

        return $specs !== [];
    }
}
