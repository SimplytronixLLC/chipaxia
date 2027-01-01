<?php

namespace App\Console\Commands;

use App\Services\Medhoryn\HistoricalFolderClassifier;
use App\Services\Medhoryn\ReadOnlyMailbox;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class MedhorynPlanMailboxScan extends Command
{
    protected $signature = 'medhoryn:plan-mailbox-scan {mailbox} {--authorize : Confirm authorized historical processing}';

    protected $description = 'Register discovered historical folders without starting extraction';

    public function handle(ReadOnlyMailbox $reader, HistoricalFolderClassifier $classifier): int
    {
        if (! $this->option('authorize') || ! config('medhoryn.enabled') || ! config('medhoryn.historical_sync')) {
            return self::FAILURE;
        }
        $mailbox = (string) $this->argument('mailbox');
        try {
            $folders = $reader->folders($mailbox);
            DB::transaction(function () use ($folders, $mailbox, $classifier) {
                foreach ($folders as $folder) {
                    $direction = $classifier->classify($folder['folder']);
                    $eligible = $folder['selectable'] && $folder['supported'] && $direction !== 'excluded_review';
                    DB::table('medhoryn_mail_scan_plan')->insertOrIgnore([
                        'mailbox' => $mailbox,
                        'folder' => $folder['folder'],
                        'direction' => in_array($direction, ['inbound', 'outbound'], true) ? $direction : 'auto',
                        'status' => $eligible ? 'queued' : 'review_required',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            });
            $this->info('Historical folder plan registered.');
            return self::SUCCESS;
        } catch (\Throwable) {
            $this->error('Historical folder planning failed.');
            return self::FAILURE;
        }
    }
}
