<?php

namespace App\Console\Commands;

use App\Models\AlternateCandidate;
use App\Models\Part;
use App\Services\AlternateDiscoveryService;
use App\Services\DistributorInventory;
use App\Services\MouserAlternateSearch;
use App\Services\PartHarvester;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class DiscoverExternalAlternates extends Command
{
    protected $signature = 'chipaxia:discover-external-alternates {part : Exact original MPN} {--import : Import eligible catalog matches} {--source=both : both, mouser or digikey} {--force : Ignore cached unsuccessful search} {--part-id= : Exact original catalog ID} {--ordering : Search known ordering variants independently}';

    protected $description = 'Search Mouser and DigiKey for technical candidates and optionally import eligible parts';

    public function handle(AlternateDiscoveryService $discovery): int
    {
        $original = Part::where('part_number', $this->argument('part'))->when($this->option('part-id'), fn ($q) => $q->whereKey((int) $this->option('part-id')))->first();
        if (! $original || ! $discovery->eligible($original)) {
            $this->error('Original IC not found or unsupported.');

            return self::FAILURE;
        }
        $source = $this->option('source');
        if (! in_array($source, ['both', 'mouser', 'digikey'], true)) {
            $this->error('Invalid source.');

            return self::FAILURE;
        }
        $local = AlternateCandidate::where('original_part_id', $original->id)
            ->where('status', 'candidate')->where('discovery_method', 'catalog_similarity_v4')
            ->where('score', '>=', 85)->with('candidatePart')->get()
            ->filter(fn ($row) => $row->candidatePart && $discovery->qualifies($original, $row->candidatePart));
        $local = $local->unique(fn ($row) => $discovery->orderingKey($row->candidatePart ?? throw new \LogicException('Missing candidate part')));
        $slots = max(0, 2 - $local->count());
        $ordering = (bool) $this->option('ordering');
        if (! $slots && ! $ordering) {
            $this->info('Two current internal candidates already qualify; external search skipped.');

            return self::SUCCESS;
        }
        $excluded = $local->pluck('candidate_part_id')
            ->merge($original->originalReplacements()->pluck('replacement_part_id'))
            ->merge(AlternateCandidate::where('original_part_id', $original->id)->where('status', '!=', 'candidate')->pluck('candidate_part_id'))->all();
        $cacheKey = 'ic-external:v74:'.hash('sha256', json_encode([
            $original->id, $original->part_number, $original->manufacturer, $original->category,
            $original->specifications, $source, $slots, $excluded, $ordering,
        ], JSON_THROW_ON_ERROR));
        if (! $this->option('force') && Cache::has($cacheKey)) {
            $this->info('Recent external preview found no eligible candidates; search skipped.');

            return self::SUCCESS;
        }
        if ($this->option('import') && (($source !== 'digikey' && ! config('harvest.mouser_show_on_site')) || ($source !== 'mouser' && ! config('harvest.digikey.show_on_site')))) {
            $this->error('External import requires permission for every selected provider.');

            return self::FAILURE;
        }
        if (! $ordering && ! $discovery->hasDiscoveryEvidence($original)) {
            $this->info('Missing mandatory discovery evidence or unsupported category; external search skipped.');

            return self::SUCCESS;
        }
        $seen = array_fill_keys($local->map(fn ($row) => $discovery->orderingKey($row->candidatePart))->all(), true);
        foreach (Part::whereIn('id', $excluded)->get() as $excludedPart) {
            $seen[$discovery->orderingKey($excludedPart)] = true;
        }
        $eligible = 0;
        $variantCount = 0;
        $variantSeen = [];
        $imported = 0;
        $skipped = ['identity_or_category' => 0, 'technical_screen' => 0, 'ordering_variant' => 0];
        $screen = function (array $products) use ($original, $discovery, $slots, $excluded, $ordering, &$variantCount, &$variantSeen, &$seen, &$eligible, &$imported, &$skipped): void {
            foreach ($products as $product) {
                if (! $ordering && $eligible >= $slots) {
                    break;
                }
                $mpn = strtoupper(trim((string) ($product['ManufacturerProductNumber'] ?? '')));
                $maker = trim((string) ($product['Manufacturer']['Name'] ?? ''));
                $category = trim((string) ($product['Category']['Name'] ?? ''));
                $description = (string) ($product['Description']['ProductDescription'] ?? '');
                $categoryEvidence = $category.' '.json_encode($product['Category'] ?? []).' '.$description;
                if (preg_match('/gate drivers?/i', $original->category)
                    && preg_match('/gate[ -]+drivers?/i', $categoryEvidence)) {
                    $category = $original->category;
                }
                if (! $mpn || ! $maker || strlen($mpn) > 255 || strlen($maker) > 255 || strcasecmp($category, $original->category) !== 0 || strcasecmp($mpn, $original->part_number) === 0) {
                    $skipped['identity_or_category']++;
                    $this->line('Skipped: '.$mpn.' | category: '.$category);

                    continue;
                }
                $category = $original->category;
                $parameters = $product['Parameters'] ?? [];
                $specs = collect(is_array($parameters) ? $parameters : [])->filter(fn ($p) => filled($p['ParameterText'] ?? null) && filled($p['ValueText'] ?? null))->mapWithKeys(fn ($p) => [$p['ParameterText'] => $p['ValueText']])->all();
                $part = new Part([
                    'part_number' => $mpn, 'manufacturer' => $maker, 'category' => $category,
                    'description' => Str::limit((string) ($product['Description']['ProductDescription'] ?? ''), 250, ''),
                    'package_type' => Str::limit((string) ($specs['Package / Case'] ?? ''), 250, '') ?: null,
                    'specifications' => $specs, 'lifecycle_status' => 'unknown',
                    'rohs_status' => 'unknown', 'rohs_compliant' => false,
                    'datasheet_url' => filter_var($product['DatasheetUrl'] ?? '', FILTER_VALIDATE_URL) ?: null,
                    'sourcing_note' => ($product['_source'] ?? 'DigiKey').' external discovery; engineering review required.',
                ]);
                $orderingKey = $discovery->orderingKey($part);
                if ($ordering && $discovery->qualifiesOrderingVariant($original, $part)) {
                    $identity = strtolower($mpn).'|'.PartHarvester::makerKey($maker);
                    if (isset($variantSeen[$identity])) {
                        continue;
                    }
                    $variantSeen[$identity] = true;
                    $existing = Part::whereRaw('upper(part_number) = ?', [$mpn])->get()->first(fn ($p) => PartHarvester::makerKey($p->manufacturer) === PartHarvester::makerKey($maker));
                    if ($existing && (in_array($existing->id, $excluded) || ! $discovery->qualifiesOrderingVariant($original, $existing))) {
                        continue;
                    }
                    $variantCount++;
                    $this->line($mpn.' | '.$maker.' | ordering variant');
                    if ($this->option('import') && ! $existing) {
                        $added = Cache::lock('ic-external-import:'.hash('sha256', $identity), 120)->block(5, function () use ($part, $mpn, $maker) {
                            return DB::transaction(function () use ($part, $mpn, $maker) {
                                if (Part::whereRaw('upper(part_number) = ?', [$mpn])->get()->contains(fn ($p) => PartHarvester::makerKey($p->manufacturer) === PartHarvester::makerKey($maker))) {
                                    return false;
                                }
                                $part->sourcing_note = 'External ordering variant; confirm packing and assembly requirements.';
                                $part->save();

                                return true;
                            });
                        });
                        if ($added) {
                            $imported++;
                        }
                    }

                    continue;
                }
                if ($ordering) {
                    continue;
                }
                if ($orderingKey === $discovery->orderingKey($original) || isset($seen[$orderingKey])) {
                    $skipped['ordering_variant']++;

                    continue;
                }
                if (! $discovery->qualifies($original, $part)) {
                    $skipped['technical_screen']++;

                    continue;
                }
                if ($eligible >= $slots) {
                    break;
                }
                $identity = strtolower($mpn).'|'.PartHarvester::makerKey($maker);

                $existing = Part::whereRaw('upper(part_number) = ?', [$mpn])->get()->first(fn ($p) => PartHarvester::makerKey($p->manufacturer) === PartHarvester::makerKey($maker));
                if ($existing && (in_array($existing->id, $excluded) || ! $discovery->qualifies($original, $existing))) {
                    continue;
                }
                $seen[$orderingKey] = true;
                $eligible++;
                $this->line($mpn.' | '.$maker.' | potential alternate');
                if (! $this->option('import')) {
                    continue;
                }
                if (! $existing) {
                    $added = Cache::lock('ic-external-import:'.hash('sha256', $identity), 120)->block(5, function () use ($part, $mpn, $maker, $original, $discovery) {
                        return DB::transaction(function () use ($part, $mpn, $maker, $original, $discovery) {
                            $duplicate = Part::whereRaw('upper(part_number) = ?', [$mpn])->get()->contains(fn ($p) => PartHarvester::makerKey($p->manufacturer) === PartHarvester::makerKey($maker));
                            if ($duplicate) {
                                return false;
                            }
                            $part->save();
                            $discovery->discoverFor($original, 2);

                            return true;
                        });
                    });
                    if ($added) {
                        $imported++;
                    }
                }
            }
        };
        $complete = true;
        $mouserProducts = [];
        if ($source !== 'digikey') {
            try {
                $suggestions = app(MouserAlternateSearch::class)->suggestions($original);
                $this->line('Mouser suggested references: '.(implode(', ', $suggestions['references']) ?: 'none'));
                foreach ($suggestions['products'] as $row) {
                    $mouserProducts[] = [
                        'ManufacturerProductNumber' => $row['ManufacturerPartNumber'] ?? '',
                        'Manufacturer' => ['Name' => $row['Manufacturer'] ?? ''],
                        'Category' => ['Name' => $row['Category'] ?? ''],
                        'Description' => ['ProductDescription' => $row['Description'] ?? ''],
                        'DatasheetUrl' => $row['DataSheetUrl'] ?? null,
                        'Parameters' => array_map(fn ($a) => ['ParameterText' => $a['AttributeName'] ?? '', 'ValueText' => $a['AttributeValue'] ?? ''], $row['ProductAttributes'] ?? []),
                        '_source' => 'Mouser',
                        '_availability' => $row['Availability'] ?? null,
                        '_moq' => $row['Min'] ?? null,
                        '_price_breaks' => $row['PriceBreaks'] ?? [],
                    ];
                }
            } catch (\Throwable) {
                $complete = false;
                $this->warn('Mouser lookup failed or quota exhausted.');
                if ($source === 'mouser') {
                    return self::FAILURE;
                }
            }
        }
        if ($this->option('import') && $source !== 'digikey' && ! config('harvest.mouser_show_on_site')) {
            $this->error('Mouser import requires permission and MOUSER_SHOW_ON_SITE=true.');

            return self::FAILURE;
        }
        if ($this->option('import') && $source !== 'mouser' && ! config('harvest.digikey.show_on_site')) {
            $this->error('Catalog import requires DigiKey permission and DIGIKEY_SHOW_ON_SITE=true.');

            return self::FAILURE;
        }
        $screen($mouserProducts);
        $id = (string) config('harvest.digikey.client_id');
        $secret = (string) config('harvest.digikey.client_secret');
        if (($ordering || $eligible < $slots) && $source !== 'mouser' && (! $id || ! $secret)) {
            $this->error('DigiKey credentials are missing.');

            return self::FAILURE;
        }
        try {
            $products = ($source === 'mouser' || (! $ordering && $eligible >= $slots)) ? [] : Cache::lock('digikey:external-search', 90)->block(5, function () use ($id, $secret, $original, &$complete, $screen, &$eligible, $slots, $ordering, $discovery) {
                $counter = 'digikey:calls:'.now()->toDateString();
                Cache::add($counter, 0, now()->addDays(2));

                $token = Cache::remember('digikey:token', now()->addMinutes(8), fn () => Http::asForm()->timeout(20)
                    ->post('https://api.digikey.com/v1/oauth2/token', ['client_id' => $id, 'client_secret' => $secret, 'grant_type' => 'client_credentials'])->throw()->json('access_token'));
                $queries = $ordering ? array_values(array_filter($discovery->orderingNumbers($original), fn ($number) => strcasecmp($number, $original->part_number) !== 0)) : $this->searchQueries($original);
                $products = [];
                foreach (array_unique($queries) as $keyword) {
                    if (! $ordering && $eligible >= $slots) {
                        break;
                    }
                    if (Cache::increment($counter) > (int) config('harvest.digikey.daily_calls')) {
                        $complete = false;
                        break;
                    }
                    $rows = Http::withToken($token)->withHeaders(['X-DIGIKEY-Client-Id' => $id])->timeout(15)
                        ->post('https://api.digikey.com/products/v4/search/keyword', ['Keywords' => $keyword, 'Limit' => 50])->throw()->json('Products') ?? [];
                    $this->line('Search: '.$keyword.'; results: '.count($rows));
                    $fresh = [];
                    foreach ($rows as $row) {
                        $key = strtolower(($row['Manufacturer']['Name'] ?? '').'|'.($row['ManufacturerProductNumber'] ?? ''));
                        if (! isset($products[$key])) {
                            $fresh[] = $row;
                        }
                        $products[$key] = $row;
                    }
                    $screen($fresh);
                }

                return array_values($products);
            });
        } catch (\Throwable) {
            $this->error('External search failed or quota exhausted. Check credentials and API access.');

            return self::FAILURE;
        }
        $products = array_merge($mouserProducts, $products);
        if ($this->option('import')) {
            $inventory = app(DistributorInventory::class);
            $captured = 0;
            foreach ($products as $row) {
                $number = strtoupper(trim((string) ($row['ManufacturerProductNumber'] ?? '')));
                $maker = PartHarvester::makerKey($row['Manufacturer']['Name'] ?? '');
                if (! $number || ! $maker) {
                    continue;
                }
                $matches = Part::whereRaw('upper(part_number) = ?', [$number])->get()
                    ->filter(fn ($p) => PartHarvester::makerKey($p->manufacturer) === $maker);
                if ($matches->count() !== 1) {
                    continue;
                }
                $match = $matches->first();
                if ($match === null) {
                    continue;
                }
                if ($match->id !== $original->id && ! ($ordering ? $discovery->qualifiesOrderingVariant($original, $match) : $discovery->qualifies($original, $match))) {
                    continue;
                }
                $inventory->capture($match, $row);
                $captured++;
            }
            $this->info("Distributor inventory observations: {$captured}");
        }
        if (! $ordering && $eligible >= $slots) {
            $this->info('Candidate target reached; remaining searches skipped.');
        }
        foreach ($skipped as $reason => $count) {
            $this->line("Rejected {$reason}: {$count}");
        }
        $this->info('External results: '.count($products)."; eligible: {$eligible}; ordering variants: {$variantCount}; imported: {$imported}");
        if (! $ordering && $this->option('import')) {
            $discovery->discoverFor($original, 2);
        }
        if ($complete && $eligible === 0 && $variantCount === 0) {
            Cache::put($cacheKey, true, now()->addDays(30));
        }

        return $complete ? self::SUCCESS : self::FAILURE;
    }

    /** @return list<string> */
    private function searchQueries(Part $original): array
    {
        $specs = [];
        foreach ($original->specifications ?? [] as $key => $value) {
            if (is_scalar($value)) {
                $specs[Str::of((string) $key)->lower()->replaceMatches('/[^a-z0-9]+/', ' ')->squish()->toString()] = trim((string) $value);
            }
        }
        $package = $specs['package case'] ?? '';
        $package = trim(explode('(', $package)[0]);
        $keys = match (true) {
            (bool) preg_match('/gate drivers?/i', $original->category) => ['driven configuration', 'high side voltage max bootstrap', 'gate type'],
            (bool) preg_match('/microcontrollers?|mcu/i', $original->category) => ['core processor', 'program memory size'],
            (bool) preg_match('/ldo|linear voltage regulator/i', $original->category) => ['voltage output min fixed', 'current output'],
            (bool) preg_match('/flash|eeprom/i', $original->category) => ['memory size', 'memory interface'],
            default => ['type', 'number of bits', 'protocol'],
        };
        $terms = [];
        foreach ($keys as $key) {
            if (isset($specs[$key]) && ! in_array(strtolower($specs[$key]), ['', '-', 'unknown', 'n/a', 'not verified'], true)) {
                $terms[] = $specs[$key];
            }
        }

        return array_values(array_unique(array_filter([
            $original->part_number,
            Str::limit(trim(implode(' ', array_merge([$original->category, $package], $terms))), 180, ''),
            Str::limit(trim($original->category.' '.$package), 180, ''),
        ])));
    }
}
