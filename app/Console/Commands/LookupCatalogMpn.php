<?php

namespace App\Console\Commands;

use App\Models\Part;
use App\Services\MouserAlternateSearch;
use App\Services\PartHarvester;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class LookupCatalogMpn extends Command
{
    protected $signature = 'chipaxia:lookup-mpn {mpn} {--source=both : mouser, digikey or both}';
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
