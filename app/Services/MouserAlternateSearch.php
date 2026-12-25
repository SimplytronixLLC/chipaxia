<?php

namespace App\Services;

use App\Models\HarvestLog;
use App\Models\Part;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use RuntimeException;

class MouserAlternateSearch
{
    public function suggestions(Part $original): array
    {
        $references = [];
        foreach ($this->lookup($original->part_number) as $row) {
            if (strcasecmp($row['ManufacturerPartNumber'] ?? '', $original->part_number) !== 0
                || PartHarvester::makerKey($row['Manufacturer'] ?? '') !== PartHarvester::makerKey($original->manufacturer)) {
                continue;
            }
            $suggestion = $row['SuggestedReplacement'] ?? null;
            if (is_string($suggestion) && trim($suggestion) !== '') {
                $references[] = trim($suggestion);
            }
        }
        $results = [];
        foreach (array_slice(array_unique($references), 0, 2) as $reference) {
            foreach ($this->lookup($reference) as $row) {
                if (strcasecmp($row['ManufacturerPartNumber'] ?? '', $reference) !== 0
                    && strcasecmp($row['MouserPartNumber'] ?? '', $reference) !== 0) {
                    continue;
                }
                $results[] = $row;
            }
        }
        return ['references' => array_unique($references), 'products' => $results];
    }

    public function exactMpn(string $mpn): array
    {
        return array_values(array_filter($this->lookup($mpn), fn ($row) =>
            strcasecmp(trim((string) ($row['ManufacturerPartNumber'] ?? '')), $mpn) === 0
            && trim((string) ($row['Manufacturer'] ?? '')) !== ''));
    }

    public function exactProducts(Part $part): array
    {
        return array_values(array_filter($this->lookup($part->part_number), fn ($row) =>
            strcasecmp($row['ManufacturerPartNumber'] ?? '', $part->part_number) === 0
            && PartHarvester::makerKey($row['Manufacturer'] ?? '') === PartHarvester::makerKey($part->manufacturer)));
    }

    private function lookup(string $reference): array
    {
        $key = (string) config('harvest.mouser_key');
        if ($key === '') {
            throw new RuntimeException('Mouser key missing.');
        }
        return Cache::lock('harvest:call', 60)->block(45, function () use ($reference, $key) {
            if (HarvestLog::callsToday() >= (int) config('harvest.daily_calls')) {
                throw new RuntimeException('Mouser daily limit reached.');
            }
            $rows = [];
            $error = null;
            try {
                $response = Http::timeout(25)->post('https://api.mouser.com/api/v1/search/partnumber?apiKey='.urlencode($key), [
                    'SearchByPartRequest' => ['mouserPartNumber' => $reference, 'partSearchOptions' => ''],
                ]);
                if ($response->failed() || $response->json('Errors')) {
                    throw new RuntimeException('Mouser search failed.');
                }
                $rows = $response->json('SearchResults.Parts') ?? [];
            } catch (\Throwable) {
                $error = 'Mouser search failed.';
            } finally {
                HarvestLog::create(['trigger' => 'manual', 'label' => Str::limit('Alternate: '.$reference, 250, ''), 'page' => 1, 'found' => count($rows), 'queued' => 0, 'part_numbers' => [], 'error' => $error]);
                Sleep::for(2100)->milliseconds();
            }
            if ($error) {
                throw new RuntimeException($error);
            }
            return $rows;
        });
    }
}
