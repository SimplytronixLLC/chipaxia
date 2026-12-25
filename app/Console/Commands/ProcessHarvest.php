<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class ProcessHarvest extends Command
{
    protected $signature = 'chipaxia:process-harvest';
    protected $description = 'Process pending harvest candidates using opt-in automation';

    public function handle(): int
    {
        if (!config('harvest.automation.enabled') || !config('harvest.mouser_show_on_site') || !config('harvest.digikey.show_on_site')) {
            $this->warn('Harvest automation disabled or publication permissions missing.');
            return self::FAILURE;
        }
        $lock = Cache::lock('harvest:automation', 7200);
        if (!$lock->get()) {
            $this->warn('Harvest processing already running.');
            return self::FAILURE;
        }
        try {
            $limit = max(1, min(100, (int) config('harvest.automation.batch_size', 20)));
            $enriched = $this->call('chipaxia:enrich-harvest', ['--limit'=>$limit, '--apply'=>true]);
            // Previously enriched candidates can still be published during API outages.
            $published = $this->call('chipaxia:publish-harvest', ['--limit'=>$limit, '--apply'=>true]);
            return $enriched === 0 && $published === 0 ? self::SUCCESS : self::FAILURE;
        } finally {
            $lock->release();
        }
    }
}
