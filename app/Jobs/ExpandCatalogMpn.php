<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;

class ExpandCatalogMpn implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;
    public int $timeout = 180;

    public function __construct(public string $mpn, public ?int $requestId = null) {}

    public static function key(string $mpn): string
    {
        return 'catalog-expansion:v1:'.hash('sha256', strtoupper(trim($mpn)));
    }

    private function record(string $outcome): void
    {
        if ($this->requestId) \Illuminate\Support\Facades\DB::table('catalog_expansion_requests')->where('id', $this->requestId)->update(['outcome'=>$outcome,'updated_at'=>now()]);
    }

    public function handle(): void
    {
        $key = self::key($this->mpn);
        if (!config('harvest.catalog_expansion.enabled')) {
            $this->record('disabled');
            Cache::put($key, 'unavailable', now()->addMinutes(15));
            return;
        }
        try {
            $exit = Artisan::call('chipaxia:lookup-mpn', ['mpn'=>$this->mpn, '--source'=>config('harvest.catalog_expansion.source'), '--import'=>true]);
            $found = \App\Models\Part::whereRaw('LOWER(part_number) = ?', [strtolower($this->mpn)])->exists();
            $this->record($exit === 0 && $found ? 'catalog_available' : 'unconfirmed');
            Cache::put($key, $exit === 0 && $found ? 'found' : 'unavailable', now()->addHours($exit === 0 && $found ? 1 : 6));
        } catch (\Throwable) {
            $this->record('failed');
            Cache::put($key, 'unavailable', now()->addMinutes(30));
        }
    }
}
