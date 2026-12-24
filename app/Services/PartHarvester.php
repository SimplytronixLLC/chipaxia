<?php

namespace App\Services;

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
    private const URL = 'https://api.mouser.com/api/v2/search/keywordandmanufacturer';

    private const PAGE_SIZE = 50;

    /** @return array{calls: int, queued: int} */
    public function run(int $maxCalls): array
    {
        $key = (string) config('harvest.mouser_key');

        if ($key === '') {
            throw new RuntimeException('MOUSER_API_KEY is not set.');
        }

        $searches = [];
        foreach ((array) config('harvest.manufacturers') as $manufacturer => $keywords) {
            foreach ($keywords as $keyword) {
                $searches[] = [$manufacturer, $keyword];
            }
        }

        $calls = 0;
        $queued = 0;
        // Carry on from the search after the last one, so every family gets a turn.
        $next = (int) Cache::get('harvest:next', 0);

        while ($searches !== [] && $calls < $maxCalls) {
            [$manufacturer, $keyword] = $searches[$next % count($searches)];
            $pageKey = 'harvest:page:'.md5($manufacturer.'|'.$keyword);
            $page = (int) Cache::get($pageKey, 1);

            if ($calls > 0) {
                Sleep::for(2100)->milliseconds(); // 30 calls a minute
            }

            $results = $this->search($key, $manufacturer, $keyword, $page);
            $calls++;

            $parts = $results['Parts'] ?? [];
            foreach ($parts as $part) {
                $queued += $this->queue($part) ? 1 : 0;
            }

            $more = $parts !== [] && $page * self::PAGE_SIZE < (int) ($results['NumberOfResult'] ?? 0);
            // After the last page, start again to pick up newly added parts.
            Cache::forever($pageKey, $more ? $page + 1 : 1);
            Cache::forever('harvest:next', ++$next);
        }

        return ['calls' => $calls, 'queued' => $queued];
    }

    private function search(string $key, string $manufacturer, string $keyword, int $page): array
    {
        try {
            $response = Http::timeout(30)->post(self::URL.'?apiKey='.urlencode($key), [
                'SearchByKeywordMfrNameRequest' => [
                    'keyword' => $keyword,
                    'manufacturerName' => $manufacturer,
                    'records' => self::PAGE_SIZE,
                    'pageNumber' => $page,
                ],
            ]);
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

        return $response->json('SearchResults') ?? [];
    }

    private function queue(array $part): bool
    {
        $mpn = strtoupper(trim((string) ($part['ManufacturerPartNumber'] ?? '')));
        $manufacturer = trim((string) ($part['Manufacturer'] ?? ''));

        if ($mpn === '' || $manufacturer === '' || mb_strlen($mpn) > 255 || mb_strlen($manufacturer) > 255) {
            return false;
        }

        if (Part::where('manufacturer', $manufacturer)->where('part_number', $mpn)->exists()) {
            return false;
        }

        // Prices and stock are not ours to keep.
        unset($part['PriceBreaks'], $part['Availability'], $part['AvailabilityInStock'], $part['AvailabilityOnOrder'], $part['FactoryStock']);

        return PartCandidate::firstOrCreate(
            ['manufacturer' => $manufacturer, 'part_number' => $mpn],
            [
                'source' => 'mouser',
                'category' => Str::limit((string) ($part['Category'] ?? ''), 250, ''),
                'description' => Str::limit((string) ($part['Description'] ?? ''), 250, ''),
                'raw_data' => json_encode($part, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            ],
        )->wasRecentlyCreated;
    }
}
