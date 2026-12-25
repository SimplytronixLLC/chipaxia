<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class ProcessHarvest extends Command
{
    protected $signature = 'chipaxia:process-harvest {--limit=0}';
    protected $description = 'Process pending harvest candidates using opt-in automation';

    public function handle(): int
    {
        if (!\App\Services\HarvestAutomationSettings::enabled() || !config('harvest.mouser_show_on_site') || !config('harvest.digikey.show_on_site')) {
            $this->warn('Harvest automation disabled or publication permissions missing.');
            return self::FAILURE;
        }
        $lock = Cache::lock('harvest:automation', 7200);
        if (!$lock->get()) {
            $this->warn('Harvest processing already running.');
            return self::FAILURE;
        }
        try {
            $settings = \App\Services\HarvestAutomationSettings::current();
            config(['harvest.automation.ca_reserve'=>$settings['ca_reserve']]);
            $limit = max(1, min(100, $settings['batch_size']));
            if ((int) $this->option('limit') > 0) $limit = min($limit, (int) $this->option('limit'));
            $enriched = $this->call('chipaxia:enrich-harvest', ['--limit'=>$limit, '--apply'=>true]);
            // Previously enriched candidates can still be published during API outages.
            $published = \App\Services\HarvestAutomationSettings::enabled() ? $this->call('chipaxia:publish-harvest', ['--limit'=>$limit, '--apply'=>true]) : 0;
            return $enriched === 0 && $published === 0 ? self::SUCCESS : self::FAILURE;
        } finally {
            $lock->release();
        }
    }
}
