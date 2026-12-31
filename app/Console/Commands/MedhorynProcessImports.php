<?php

namespace App\Console\Commands;

use App\Services\BackgroundWorkerMonitor;
use App\Services\Medhoryn\ImportProcessor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class MedhorynProcessImports extends Command
{
    protected $signature = 'medhoryn:process-imports';

    protected $description = 'Process one bounded MEDHORYN import batch';

    public function handle(ImportProcessor $processor, BackgroundWorkerMonitor $monitor): int
    {
        if (! config('medhoryn.enabled')) {
            return self::SUCCESS;
        }
        $lock = Cache::lock('medhoryn:import-worker', 300);
        if (! $lock->get()) {
            return self::SUCCESS;
        }
        try {
            $id = DB::table('medhoryn_imports')->whereIn('status', ['pending', 'processing'])->whereNotNull('storage_path')->orderBy('id')->value('id');
            if ($id) {
                $runId = $monitor->start('medhoryn.import');
                try {
                    $processor->step((int) $id);
                    $import = DB::table('medhoryn_imports')->where('id', $id)->first();
                    $counts = ['import_id' => (int) $id, 'accepted' => (int) $import->accepted, 'rejected' => (int) $import->rejected, 'requirements_added' => (int) $import->requirements_added];
                    $monitor->progress($runId, (int) $import->processed, $counts);
                    $monitor->finish($runId, true, $counts);
                } catch (\Throwable $e) {
                    $monitor->finish($runId, false);
                    DB::table('medhoryn_imports')->where('id', $id)->whereIn('status', ['pending', 'processing'])->update(['status' => 'failed', 'failure_code' => 'batch_failed', 'updated_at' => now()]);
                    $this->error('Import batch failed. Checkpoint retained for review.');

                    return self::FAILURE;
                }
            }

            return self::SUCCESS;
        } finally {
            $lock->release();
        }
    }
}
