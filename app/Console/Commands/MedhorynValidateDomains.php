<?php

namespace App\Console\Commands;

use App\Services\BackgroundWorkerMonitor;
use App\Services\Medhoryn\DomainValidator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class MedhorynValidateDomains extends Command
{
    protected $signature = 'medhoryn:validate-domains';

    protected $description = 'Check contact email domains without sending email';

    public function handle(DomainValidator $validator, BackgroundWorkerMonitor $monitor): int
    {
        if (! config('medhoryn.enabled')) {
            return self::SUCCESS;
        }
        $lock = Cache::lock('medhoryn:domain-validation', 300);
        if (! $lock->get()) {
            return self::SUCCESS;
        }
        $run = null;
        $counts = [];
        $processed = 0;
        try {
            $domains = DB::table('medhoryn_contacts as c')->leftJoin('medhoryn_domain_checks as d', 'd.domain', '=', 'c.domain')
                ->whereNull('c.suppressed_at')->where('c.status', 'unverified')
                ->where(fn ($q) => $q->whereNull('d.domain')->orWhere('d.retry_at', '<=', now()))
                ->distinct()->orderBy('c.domain')->limit(25)->pluck('c.domain');
            $run = $monitor->start('medhoryn.domain-validation', $domains->count());
            $start = microtime(true);
            foreach ($domains as $domain) {
                if (microtime(true) - $start > 30) {
                    break;
                }
                $outcome = $validator->check($domain);
                DB::table('medhoryn_domain_checks')->updateOrInsert(['domain' => $domain], [
                    'outcome' => $outcome, 'checked_at' => now(), 'retry_at' => now()->addDays($outcome === 'dns_unknown' ? 1 : 7),
                ]);
                $counts[$outcome] = ($counts[$outcome] ?? 0) + 1;
                $monitor->progress($run, ++$processed, $counts);
            }
            $monitor->finish($run, true, $counts);

            return self::SUCCESS;
        } catch (\Throwable $e) {
            if ($run !== null) {
                $monitor->finish($run, false, $counts);
            }

            return self::FAILURE;
        } finally {
            $lock->release();
        }
    }
}
