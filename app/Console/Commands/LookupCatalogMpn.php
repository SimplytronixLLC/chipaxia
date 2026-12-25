<?php

namespace App\Console\Commands;

use App\Models\Part;
use App\Services\MouserAlternateSearch;
use App\Services\PartHarvester;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LookupCatalogMpn extends Command
{
    protected $signature = 'chipaxia:lookup-mpn {mpn} {--source=both : mouser, digikey or both} {--import : Publish a unique permitted exact match}';
    protected $description = 'Preview exact external manufacturer part matches without importing or publishing';

    public function handle(MouserAlternateSearch $mouser): int
    {
        $mpn = trim((string) $this->argument('mpn'));
        $source = $this->option('source');
        if ($mpn === '' || strlen($mpn) > 120 || !in_array($source, ['mouser', 'digikey', 'both'], true)) {
            $this->error('Invalid MPN or source.');
            return self::FAILURE;
        }
        $existing = Part::whereRaw('LOWER(part_number) = ?', [strtolower($mpn)])->get(['id','part_number','manufacturer']);
        if ($existing->isNotEmpty()) {
            foreach ($existing as $part) $this->line("Catalog: {$part->part_number} | {$part->manufacturer} | ID {$part->id}");
            return self::SUCCESS;
        }
        $matches = [];
        $failed = false;
        foreach (['mouser', 'digikey'] as $provider) {
            if ($source !== 'both' && $source !== $provider) continue;
            try {
                $rows = $provider === 'mouser' ? $mouser->exactMpn($mpn) : $this->digikey($mpn);
                foreach ($rows as $row) {
                    $number = trim((string) ($provider === 'mouser' ? ($row['ManufacturerPartNumber'] ?? '') : ($row['ManufacturerProductNumber'] ?? '')));
                    $maker = trim((string) ($provider === 'mouser' ? ($row['Manufacturer'] ?? '') : ($row['Manufacturer']['Name'] ?? '')));
                    if (strcasecmp($number, $mpn) !== 0 || $maker === '' || PartHarvester::makerKey($maker) === '') continue;
                    $key = PartHarvester::makerKey($maker);
                    $matches[$key] ??= ['number'=>$number,'maker'=>$maker,'sources'=>[]];
                    $matches[$key]['sources'][$provider] = true;
                    $matches[$key]['rows'][$provider] = $row;
                }
            } catch (\Throwable) {
                $this->warn(ucfirst($provider).' lookup unavailable or quota exhausted.');
                $failed = true;
            }
        }
        foreach ($matches as $match) {
            $this->line($match['number'].' | '.$match['maker'].' | '.implode(', ', array_keys($match['sources'])));
        }
        $this->info('Exact manufacturer identities: '.count($matches));
        if (count($matches) > 1) $this->warn('Ambiguous manufacturer identity.');
        if ($failed) $this->warn('Incomplete provider coverage; do not interpret as a confirmed absence.');
        if ($this->option('import')) {
            if ($failed || count($matches) !== 1) {
                $this->warn('Import requires one exact identity and successful selected provider lookups.');
                return self::FAILURE;
            }
            $match = reset($matches);
            $provider = isset($match['rows']['digikey']) && config('harvest.digikey.show_on_site') ? 'digikey' : 'mouser';
            if (!isset($match['rows'][$provider]) || !config($provider === 'digikey' ? 'harvest.digikey.show_on_site' : 'harvest.mouser_show_on_site')) {
                $this->error('Publication permission is not enabled for a matching provider.');
                return self::FAILURE;
            }
            $row = $match['rows'][$provider];
            $specs = [];
            foreach (($provider === 'digikey' ? ($row['Parameters'] ?? []) : ($row['ProductAttributes'] ?? [])) as $attribute) {
                $name = trim((string) ($attribute['ParameterText'] ?? $attribute['AttributeName'] ?? ''));
                $value = trim((string) ($attribute['ValueText'] ?? $attribute['AttributeValue'] ?? ''));
                if ($name !== '' && $value !== '' && !preg_match('/packaging|programmable|price|stock|availability|lead.time|minimum.order|mouser|digi.?key/i', $name)) $specs[$name] = $value;
            }
            $category = trim((string) ($provider === 'digikey' ? ($row['Category']['Name'] ?? '') : ($row['Category'] ?? '')));
            $description = trim((string) ($provider === 'digikey' ? ($row['Description']['ProductDescription'] ?? '') : ($row['Description'] ?? '')));
            if ($category === '' || $description === '' || strlen($match['maker']) > 255) {
                $this->error('Missing required catalog metadata.');
                return self::FAILURE;
            }
            $url = $row['DatasheetUrl'] ?? null;
            $url = is_string($url) && filter_var($url, FILTER_VALIDATE_URL) && in_array(parse_url($url, PHP_URL_SCHEME), ['https','http'], true) ? $url : null;
            $part = Cache::lock('ic-external-import:'.hash('sha256', strtolower($mpn).'|'.PartHarvester::makerKey($match['maker'])), 120)->block(5, function () use ($mpn, $match, $provider, $category, $description, $specs, $url) {
                return DB::transaction(function () use ($mpn, $match, $provider, $category, $description, $specs, $url) {
                    $existing = Part::whereRaw('LOWER(part_number) = ?', [strtolower($mpn)])->get();
                    if ($existing->isNotEmpty()) {
                        if ($existing->count() === 1 && PartHarvester::makerKey($existing->first()->manufacturer) === PartHarvester::makerKey($match['maker'])) return $existing->first();
                        throw new \RuntimeException('Conflicting catalog identity.');
                    }
                    $part = new Part([
                        'part_number' => strtoupper($match['number']), 'manufacturer' => $match['maker'],
                        'category' => Str::limit($category, 250, ''), 'description' => Str::limit($description, 250, ''),
                        'specifications' => $specs, 'package_type' => Str::limit($specs['Package / Case'] ?? '', 250, '') ?: null,
                        'lifecycle_status' => 'unknown', 'rohs_status' => 'unknown', 'rohs_compliant' => false,
                        'datasheet_url' => $url, 'sourcing_note' => 'External catalog discovery; request availability confirmation.',
                    ]);
                    $part->data_source = $provider === 'digikey' ? 'DigiKey' : 'Mouser';
                    $part->specs_source = $part->data_source;
                    $part->save();
                    return $part;
                });
            });
            $this->info('Catalog ID: '.$part->id.' | /catalog/'.$part->id);
            if ($part->wasRecentlyCreated) {
                try {
                    $discovery = app(\App\Services\AlternateDiscoveryService::class);
                    if ($discovery->hasDiscoveryEvidence($part)) {
                        $summary = Cache::lock('ic-discovery:part:'.$part->id, 180)->get(fn () =>
                            DB::transaction(fn () => $discovery->discoverFor($part, 2)));
                        if (is_array($summary)) {
                            $this->info('Local alternate discovery: '.$summary['created'].' created, '.$summary['updated'].' refreshed.');
                        } else {
                            $this->warn('Local alternate discovery busy; catalog import retained.');
                        }
                    } else {
                        $this->info('Local alternate discovery skipped: insufficient technical evidence or unsupported category.');
                    }
                } catch (\Throwable $e) {
                    report($e);
                    $this->warn('Local alternate discovery failed; catalog import retained.');
                }
            }
            return self::SUCCESS;
        }
        $this->info('Preview only. No catalog records or inventory imported.');
        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function digikey(string $mpn): array
    {
        $id = (string) config('harvest.digikey.client_id');
        $secret = (string) config('harvest.digikey.client_secret');
        if ($id === '' || $secret === '') throw new \RuntimeException('Missing credentials.');
        return Cache::lock('digikey:call', 90)->block(5, function () use ($mpn, $id, $secret) {
            $counter = 'digikey:calls:'.now()->toDateString();
            Cache::add($counter, 0, now()->addDays(2));
            if ((int) Cache::get($counter) >= (int) config('harvest.digikey.daily_calls')) throw new \RuntimeException('Quota exhausted.');
            $token = Cache::remember('digikey:token', now()->addMinutes(8), fn () => Http::asForm()->timeout(20)
                ->post('https://api.digikey.com/v1/oauth2/token', ['client_id'=>$id,'client_secret'=>$secret,'grant_type'=>'client_credentials'])
                ->throw()->json('access_token'));
            if (!is_string($token) || $token === '') throw new \RuntimeException('Missing token.');
            Cache::increment($counter);
            $rows = Http::withToken($token)->withHeaders(['X-DIGIKEY-Client-Id'=>$id])->timeout(20)
                ->post('https://api.digikey.com/products/v4/search/keyword', ['Keywords'=>$mpn,'Limit'=>10])->throw()->json('Products');
            if (!is_array($rows)) throw new \RuntimeException('Unexpected response.');
            return $rows;
        });
    }
}
