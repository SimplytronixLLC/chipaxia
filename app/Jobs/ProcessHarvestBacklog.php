<?php
namespace App\Jobs;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use App\Services\HarvestAutomationSettings;
class ProcessHarvestBacklog implements ShouldQueue {
    use Queueable;
    public $tries=1;
    public $timeout=180;
    public function failed(\Throwable $e): void {
        Cache::forget('harvest:backlog:queued');
        Cache::put('harvest:backlog:status','batch failed',now()->addDay());
    }
    public function handle(): void {
        try {
            if (Cache::has('harvest:backlog:pause') || !HarvestAutomationSettings::enabled()) {
                Cache::put('harvest:backlog:status','paused',now()->addDay());
                return;
            }
            Cache::put('harvest:backlog:status','running',now()->addDay());
            // Small bounded batches fit the database queue visibility timeout.
            $exit=Artisan::call('chipaxia:process-harvest',['--limit'=>2]);
            Cache::put('harvest:backlog:status',$exit===0?'batch finished':'batch failed',now()->addDay());
        } finally {
            Cache::forget('harvest:backlog:queued');
        }
    }
}
