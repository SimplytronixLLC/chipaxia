<?php

namespace App\Services;

use App\Models\HarvestLog;
use App\Models\HarvestSearch;
use App\Models\Part;
use App\Models\PartCandidate;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Finds parts the catalog does not list yet and queues them for review.
 * Nothing is published from here.
 */
class PartHarvester
{
    private const URL = 'https://api.mouser.com/api';

    private const PAGE_SIZE = 50;

    /** @return array{calls: int, queued: int} */
    public function run(int $maxCalls): array
    {
        HarvestLog::where('created_at', '<', now()->subDays(30))->delete();

        $calls = 0;
        $queued = 0;

        while ($calls < $maxCalls && ($log = $this->step('schedule'))) {
            $calls++;
            $queued += $log->queued;

            if ($log->error) {
                throw new RuntimeException($log->error);
            }
        }

        return ['calls' => $calls, 'queued' => $queued];
    }

    /**
     * Makes one API call for the given search. Without one, it stays on the keyword
     * it is part way through, then moves to the one that has waited longest.
     * Returns null when there is nothing to search or today's limit is used up.
     */
    public function step(string $trigger, ?HarvestSearch $search = null): ?HarvestLog
    {
        $key = (string) config('harvest.mouser_key');

        if ($key === '') {
            throw new RuntimeException('MOUSER_API_KEY is not set.');
        }

        // One call at a time, so manual and scheduled runs cannot break the rate limit.
        return Cache::lock('harvest:call', 60)->block(45, function () use ($key, $trigger, $search) {
            if (HarvestLog::callsToday() >= (int) config('harvest.daily_calls')) {
                return null;
            }

            $search = $search
                ? $search->fresh()
                : HarvestSearch::where('is_active', true)
                    // A keyword whose last call failed gives up its place, so it cannot block the rest.
                    ->orderByRaw('case when next_page > 1 and last_failed = 0 then 0 else 1 end')
                    ->orderBy('last_run_at')->orderBy('id')->first();

            if (! $search) {
                return null;
            }

            $page = $search->next_page;
            $found = [];
            $queued = [];
            $error = null;
            $more = true;

            try {
                $results = $this->search($key, $search, $page);
                $found = $results['Parts'] ?? [];

                foreach ($found as $part) {
                    if ($mpn = $this->queue($part, $search)) {
                        $queued[] = $mpn;
                    }
                }

                $more = $found !== [] && $page * self::PAGE_SIZE < (int) ($results['NumberOfResult'] ?? 0);
                // After the last page, start again to pick up newly added parts.
                $search->next_page = $more ? $page + 1 : 1;
            } catch (RuntimeException $e) {
                // The page is kept, so it is tried again next time.
                $error = Str::limit(str_replace($key, '***', $e->getMessage()), 250, '');
            }

            $search->last_run_at = now();
            $search->last_failed = $error !== null;
            $search->queued_total += count($queued);
            $search->save();

            $log = HarvestLog::create([
                'trigger' => $trigger,
                'label' => Str::limit($search->label(), 250, ''),
                'page' => $page,
                'found' => count($found),
                'queued' => count($queued),
                'part_numbers' => $queued,
                'error' => $error,
            ]);

            Sleep::for(2100)->milliseconds(); // 30 calls a minute

            return $log;
        });
    }

    /**
     * @return array<mixed>
     */
    private function search(string $key, HarvestSearch $search, int $page): array
    {
        return $this->call($key, '/v1/search/keyword', ['SearchByKeywordRequest' => [
            'keyword' => $search->keyword,
            'records' => self::PAGE_SIZE,
            'startingRecord' => ($page - 1) * self::PAGE_SIZE,
        ]])['SearchResults'] ?? [];
    }

    /**
     * @param array<string, mixed> $body
     * @return array<mixed>
     */
    private function call(string $key, string $path, array $body): array
    {
        $url = self::URL.$path.'?apiKey='.urlencode($key);

        try {
            $response = Http::timeout(30)->post($url, $body);
        } catch (Throwable) {
            // The original message holds the URL, which contains the key.
            throw new RuntimeException('Could not reach Mouser.');
        }

        if ($response->failed()) {
            throw new RuntimeException('Mouser returned HTTP '.$response->status().'.');
        }

        if ($errors = $response->json('Errors')) {
            throw new RuntimeException('Mouser error: '.($errors[0]['Message'] ?? 'unknown'));
        }

        return $response->json() ?? [];
    }

    /** "Microchip", "Microchip Technology" and "Microchip Technology / Atmel" are one maker. */
    public static function makerKey(string $name): string
    {
        $name = Str::lower(Str::before($name, '/'));
        $name = preg_replace('/\b(technology|technologies|semiconductors?|inc|incorporated|corp|corporation|ltd)\b/', '', $name);

        return preg_replace('/[^a-z0-9]/', '', $name);
    }

    /** @return string|null The part number, if it was newly queued. */
    /**
     * @param array<string, mixed> $part
     */
    private function queue(array $part, HarvestSearch $search): ?string
    {
        if ($search->category && ! str_contains(Str::lower((string) ($part['Category'] ?? '')), Str::lower($search->category))) {
            return null;
        }

        $mpn = strtoupper(trim((string) ($part['ManufacturerPartNumber'] ?? '')));
        $manufacturer = trim((string) ($part['Manufacturer'] ?? ''));

        if ($mpn === '' || $manufacturer === '' || mb_strlen($mpn) > 255 || mb_strlen($manufacturer) > 255) {
            return null;
        }

        // Already listed, or already queued, under any spelling of the maker's name.
        $maker = self::makerKey($manufacturer);

        // The manufacturer on a search filters what comes back.
        if ($search->manufacturer && self::makerKey($search->manufacturer) !== $maker) {
            return null;
        }

        $known = Part::where('part_number', $mpn)->pluck('manufacturer')
            ->concat(PartCandidate::where('part_number', $mpn)->pluck('manufacturer'));

        if ($known->contains(fn (string $name) => self::makerKey($name) === $maker)) {
            return null;
        }

        // Prices and stock are not ours to keep.
        unset($part['PriceBreaks'], $part['Availability'], $part['AvailabilityInStock'], $part['AvailabilityOnOrder'], $part['FactoryStock']);

        $candidate = PartCandidate::firstOrCreate(
            ['manufacturer' => $manufacturer, 'part_number' => $mpn],
            [
                'source' => 'mouser',
                'category' => Str::limit((string) ($part['Category'] ?? ''), 250, ''),
                'description' => Str::limit((string) ($part['Description'] ?? ''), 250, ''),
                'raw_data' => json_encode($part, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            ],
        );

        return $candidate->wasRecentlyCreated ? $mpn : null;
    }
}
