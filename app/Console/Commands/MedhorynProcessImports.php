<?php
namespace App\Console\Commands;

use App\Services\Medhoryn\ImportProcessor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class MedhorynProcessImports extends Command
{
    protected $signature = 'medhoryn:process-imports';
    protected $description = 'Process one bounded MEDHORYN import batch';
    public function handle(ImportProcessor $processor): int
    {
        if (!config('medhoryn.enabled')) {
            return self::SUCCESS;
        }
        $lock = Cache::lock('medhoryn:import-worker',300);
        if (!$lock->get()) {
            return self::SUCCESS;
        }
        try {
            $id = DB::table('medhoryn_imports')->whereIn('status',['pending','processing'])->whereNotNull('storage_path')->orderBy('id')->value('id');
            if ($id) {
                try {
                    $processor->step((int)$id);
                } catch (\Throwable $e) {
                    DB::table('medhoryn_imports')->where('id',$id)->whereIn('status',['pending','processing'])->update(['status'=>'failed','failure_code'=>'batch_failed','updated_at'=>now()]);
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
