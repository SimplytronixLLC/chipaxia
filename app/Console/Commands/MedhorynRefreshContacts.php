<?php

namespace App\Console\Commands;

use App\Services\BackgroundWorkerMonitor;
use App\Services\Medhoryn\ContactLifecycle;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class MedhorynRefreshContacts extends Command
{
    protected $signature = 'medhoryn:refresh-contacts';

    protected $description = 'Refresh a bounded batch of contact lifecycle states';

    public function handle(ContactLifecycle $lifecycle, BackgroundWorkerMonitor $monitor): int
    {
        if (! config('medhoryn.enabled')) {
            return self::SUCCESS;
        }

        $lock = Cache::lock('medhoryn:refresh-contacts', 300);
        if (! $lock->get()) {
            return self::SUCCESS;
        }

        $run = null;
        $counts = [];
        try {
            $cursor = (int) Cache::get('medhoryn:lifecycle-cursor', 0);
            $ids = DB::table('medhoryn_contacts')->where('id', '>', $cursor)
                ->orderBy('id')->limit(100)->pluck('id');
            $run = $monitor->start('medhoryn.lifecycle', $ids->count());
            $processed = 0;
            foreach ($ids as $id) {
                $status = $lifecycle->refresh((int) $id) ?? 'missing';
                $counts[$status] = ($counts[$status] ?? 0) + 1;
                Cache::forever('medhoryn:lifecycle-cursor', (int) $id);
                $monitor->progress($run, ++$processed, $counts);
            }
            if ($ids->count() < 100) {
                Cache::forget('medhoryn:lifecycle-cursor');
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
