<?php

namespace App\Console\Commands;

use App\Models\Part;
use App\Services\AlternateDiscoveryService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BackfillDiscoveryPackages extends Command
{
    protected $signature = 'chipaxia:index-discovery-packages {--limit=10000} {--after-id=0} {--rebuild}';

    protected $description = 'Backfill normalized package fingerprints without changing catalog specifications';

    public function handle(AlternateDiscoveryService $service): int
    {
        $remaining = max(1, min(500000, (int) $this->option('limit')));
        $last = (int) $this->option('after-id');
        $count = 0;
        while ($remaining > 0) {
            $rows = Part::query()->select('id', 'specifications')->where('id', '>', $last)
                ->when(! $this->option('rebuild'), fn ($q) => $q->whereNull('discovery_package_key'))
                ->orderBy('id')->limit(min(500, $remaining))->get();
            if ($rows->isEmpty()) {
                break;
            }
            DB::transaction(function () use ($rows, $service) {
                foreach ($rows as $part) {
                    DB::table('parts')->where('id', $part->id)
                        ->where(function ($q) use ($part) {
                            $raw = $part->getRawOriginal('specifications');
                            if ($raw === null) {
                                $q->whereNull('specifications');
                            } else {
                                $q->where('specifications', $raw);
                            }
                        })->update(['discovery_package_key' => $service->packageKey($part->specifications ?? [])]);
                }
            });
            $last = $rows->last()->id;
            $count += $rows->count();
            $remaining -= $rows->count();
        }
        $this->info("Processed {$count}; last ID {$last}; unindexed: ".Part::whereNull('discovery_package_key')->count());

        return self::SUCCESS;
    }
}
