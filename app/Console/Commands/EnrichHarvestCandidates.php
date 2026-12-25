<?php

namespace App\Console\Commands;

use App\Models\PartCandidate;
use App\Services\DigiKeyClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class EnrichHarvestCandidates extends Command
{
    protected $signature = 'chipaxia:enrich-harvest {--limit=20 : Maximum CA lookups} {--apply : Perform API lookups} {--backlog : Continue up to the shared daily budget}';
    protected $description = 'Enrich pending harvested candidates without publishing them';

    public function handle(DigiKeyClient $client): int
    {
        $limit = max(1, min(100, (int) $this->option('limit')));
        $apply = (bool) $this->option('apply');
        if ($this->option('backlog')) {
            if (!$apply) { $this->warn('Backlog mode requires --apply.'); return self::FAILURE; }
            $limit = max(0, (int) config('harvest.digikey.daily_calls') - max(0, (int) config('harvest.automation.ca_reserve',100)));
        }
        $deadline = microtime(true) + 6000;
        $lock = Cache::lock('harvest:ca-enrichment', 7200);
        if (!$lock->get()) {
            $this->warn('Another enrichment batch is running.');
            return self::FAILURE;
        }
        try {
            $attempted = $found = $missing = 0;
            foreach (PartCandidate::where('status', 'pending')->where('source', 'mouser')->where(fn ($q) => $q->whereNull('ca_retry_at')->orWhere('ca_retry_at', '<=', now()))->lazyById(200) as $candidate) {
                $raw = json_decode($candidate->raw_data, true);
                if (!is_array($raw) || !empty($raw['DigiKey']['specs'])) continue;
                $key = 'harvest:ca-retry:'.$candidate->id;
                if (Cache::has($key)) continue;
                if (!empty($raw['DigiKey']['fetched_at'])) {
                    try {
                        if (\Illuminate\Support\Carbon::parse($raw['DigiKey']['fetched_at'])->gt(now()->subDays(7))) continue;
                    } catch (\Throwable) {
                        continue;
                    }
                }
                if ($attempted >= $limit || microtime(true) >= $deadline) break;
                if ($apply && (int) Cache::get('digikey:calls:'.now()->toDateString(), 0) >= max(0, (int) config('harvest.digikey.daily_calls') - max(0, (int) config('harvest.automation.ca_reserve', 100)))) {
                    $this->warn('CA reserve reached; remaining candidates retained.');
                    break;
                }
                $attempted++;
                if (!$apply) {
                    $this->line($candidate->part_number.' | '.$candidate->manufacturer);
                    continue;
                }
                try {
                    if ($client->lookup($candidate, max(0, (int) config('harvest.automation.ca_reserve', 100)))) {
                        $found++;
                        $candidate->forceFill(['ca_retry_at'=>null])->save();
                    } else {
                        $missing++;
                        $candidate->forceFill(['ca_retry_at'=>now()->addDays(7)])->save();
                        Cache::put($key, true, now()->addDays(7));
                    }
                } catch (\Throwable) {
                    $candidate->forceFill(['ca_retry_at'=>now()->addHour()])->save();
                    Cache::put($key, true, now()->addHour());
                    $this->warn('CA lookup failed; stopping batch. Candidate retained.');
                    return self::FAILURE;
                }
            }
            $this->info("Selected: {$attempted}; enriched: {$found}; no specs: {$missing}.");
            if (!$apply) $this->info('Preview only. Use --apply to fetch specifications.');
            return self::SUCCESS;
        } finally {
            $lock->release();
        }
    }
}
