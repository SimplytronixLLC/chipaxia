<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class MedhorynRunMailboxPlan extends Command
{
    protected $signature = 'medhoryn:run-mailbox-plan';
    protected $description = 'Process one queued historical folder window';

    public function handle(): int
    {
        if (! config('medhoryn.enabled') || ! config('medhoryn.historical_sync')) {
            return self::SUCCESS;
        }
        $lock = Cache::lock('medhoryn:mailbox-plan', 900);
        if (! $lock->get()) {
            return self::SUCCESS;
        }
        try {
            $plan = DB::table('medhoryn_mail_scan_plan')->where('status', 'queued')
                ->where(fn ($q) => $q->whereNull('retry_at')->orWhere('retry_at', '<=', now()))
                ->orderBy('updated_at')->orderBy('id')->first();
            if ($plan === null) {
                return self::SUCCESS;
            }
            try {
                $exit = $this->call('medhoryn:scan-mailbox', [
                    'mailbox' => $plan->mailbox,
                    'folder' => $plan->folder,
                    '--direction' => $plan->direction,
                ]);
            } catch (\Throwable) {
                $exit = self::FAILURE;
            }
            $complete = $exit === self::SUCCESS && DB::table('medhoryn_mail_checkpoints')
                ->where('mailbox', $plan->mailbox)->where('folder', $plan->folder)
                ->whereNotNull('completed_at')->exists();
            $attempts = $exit === self::SUCCESS ? 0 : (int) $plan->attempts + 1;
            DB::table('medhoryn_mail_scan_plan')->where('id', $plan->id)->update([
                'status' => $complete ? 'scan_complete' : ($attempts >= 3 ? 'failed_review' : 'queued'),
                'attempts' => $attempts,
                'retry_at' => $attempts > 0 && $attempts < 3 ? now()->addMinutes(15 * $attempts) : null,
                'updated_at' => now(),
            ]);
            return $exit;
        } finally {
            $lock->release();
        }
    }
}
