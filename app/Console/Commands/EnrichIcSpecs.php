<?php

namespace App\Console\Commands;

use App\Models\Part;
use App\Services\AlternateDiscoveryService;
use App\Services\MouserAlternateSearch;
use App\Services\PartHarvester;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class EnrichIcSpecs extends Command
{
    protected $signature = 'chipaxia:enrich-ic-specs {part} {--source=both : both, mouser or digikey}';

    protected $description = 'Preview missing mandatory IC specifications from exact distributor matches';

    public function handle(AlternateDiscoveryService $discovery, MouserAlternateSearch $mouser): int
    {
        $parts = Part::where('part_number', $this->argument('part'))->limit(2)->get();
        if ($parts->count() !== 1) {
            $this->error('Original MPN missing or ambiguous.');

            return self::FAILURE;
        }
        $part = $parts->first();
        $missing = $discovery->missingDiscoverySpecs($part);
        if (! $missing) {
            $this->info($discovery->hasDiscoveryEvidence($part) ? 'Mandatory evidence already complete.' : 'Unsupported category.');

            return self::SUCCESS;
        }
        $this->line('Missing: '.implode(', ', $missing));
        $source = $this->option('source');
        if (! in_array($source, ['both', 'mouser', 'digikey'], true)) {
            return self::FAILURE;
        }
        $found = [];
        $failed = false;
        foreach (['mouser', 'digikey'] as $provider) {
            if ($source !== 'both' && $source !== $provider) {
                continue;
            }
            try {
                $rows = $provider === 'mouser' ? $mouser->exactProducts($part) : $this->digikey($part);
                foreach ($rows as $row) {
                    $attributes = $provider === 'mouser' ? ($row['ProductAttributes'] ?? []) : ($row['Parameters'] ?? []);
                    foreach ($attributes as $attribute) {
                        $key = $attribute['AttributeName'] ?? $attribute['ParameterText'] ?? '';
                        $value = $attribute['AttributeValue'] ?? $attribute['ValueText'] ?? '';
                        foreach ($discovery->enrichmentFields($part, [$key => $value]) as $field => $evidence) {
                            $found[$field][$provider][] = $evidence;
                        }
                    }
                }
            } catch (\Throwable $e) {
                $failed = true;
                $this->warn($provider.' lookup failed or quota unavailable.');
            }
        }
        foreach ($missing as $field) {
            $sources = $found[$field] ?? [];
            $values = array_unique(array_map(fn ($v) => Str::of($v)->lower()->squish()->toString(), array_merge([], ...array_values($sources))));
            $this->line($field.': '.(! $values ? 'not found' : (count($values) > 1 ? 'conflicting evidence ' : 'proposed ').json_encode($sources, JSON_UNESCAPED_UNICODE)));
        }
        $this->info('Preview only. No catalog specifications changed.');

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return array<mixed>
     */
    private function digikey(Part $part): array
    {
        $id = (string) config('harvest.digikey.client_id');
        $secret = (string) config('harvest.digikey.client_secret');
        if (! $id || ! $secret) {
            throw new \RuntimeException('Credentials missing');
        }

        return Cache::lock('digikey:external-search', 90)->block(5, function () use ($part, $id, $secret) {
            $counter = 'digikey:calls:'.now()->toDateString();
            Cache::add($counter, 0, now()->addDays(2));
            if (Cache::increment($counter) > (int) config('harvest.digikey.daily_calls')) {
                throw new \RuntimeException('Quota exhausted');
            }
            $token = Cache::remember('digikey:token', now()->addMinutes(8), fn () => Http::asForm()->timeout(20)
                ->post('https://api.digikey.com/v1/oauth2/token', ['client_id' => $id, 'client_secret' => $secret, 'grant_type' => 'client_credentials'])->throw()->json('access_token'));
            $rows = Http::withToken($token)->withHeaders(['X-DIGIKEY-Client-Id' => $id])->timeout(20)
                ->post('https://api.digikey.com/products/v4/search/keyword', ['Keywords' => $part->part_number, 'Limit' => 10])->throw()->json('Products') ?? [];

            return array_values(array_filter($rows, fn ($row) => strcasecmp($row['ManufacturerProductNumber'] ?? '', $part->part_number) === 0
                && PartHarvester::makerKey($row['Manufacturer']['Name'] ?? '') === PartHarvester::makerKey($part->manufacturer)));
        });
    }
}
