<?php

namespace App\Console\Commands;

use App\Services\BackgroundWorkerMonitor;
use App\Services\Medhoryn\HistoricalMessageProcessor;
use App\Services\Medhoryn\HistoricalDirectionDetector;
use Illuminate\Support\Facades\DB;
use App\Services\Medhoryn\MailCheckpoint;
use App\Services\Medhoryn\ReadOnlyMailbox;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

final class MedhorynScanMailbox extends Command
{
    protected $signature = 'medhoryn:scan-mailbox {mailbox} {folder=INBOX} {--direction=inbound}';

    protected $description = 'Process one authorized historical mailbox window';

    public function handle(ReadOnlyMailbox $reader, MailCheckpoint $checkpoint, HistoricalMessageProcessor $processor, BackgroundWorkerMonitor $monitor, HistoricalDirectionDetector $detector): int
    {
        if (! config('medhoryn.enabled') || ! config('medhoryn.historical_sync')) {
            return self::FAILURE;
        }
        $mailbox = (string) $this->argument('mailbox');
        $folder = (string) $this->argument('folder');
        $direction = (string) $this->option('direction');
        if (! in_array($direction, ['inbound', 'outbound', 'auto'], true)) {
            return self::FAILURE;
        }
        $lock = Cache::lock('medhoryn:mailbox-scan', 600);
        if (! $lock->get()) {
            return self::SUCCESS;
        }
        $run = null;
        $counts = ['messages' => 0, 'records' => 0];
        try {
            $run = $monitor->start('medhoryn.mailbox');
            $status = $reader->probe($mailbox, $folder);
            $validity = $status['uid_validity'];
            $cursor = $checkpoint->cursor($mailbox, $folder, $validity);
            $end = $checkpoint->snapshot($mailbox, $folder, $validity, $status['snapshot_uid']);
            if ($cursor >= $end) {
                $checkpoint->complete($mailbox, $folder, $validity);
                $monitor->finish($run, true, $counts);
                $this->info('Historical folder snapshot already complete.');
                return self::SUCCESS;
            }
            $window = $reader->readWindow($mailbox, $folder, $cursor, 20, $end);
            if ($window['uid_validity'] !== $validity) {
                throw new \RuntimeException('Mailbox UID validity changed.');
            }
            foreach ($window['messages'] as $message) {
                $actualDirection = $direction === 'auto' ? $detector->detect($message['header']) : $direction;
                if ($actualDirection === 'direction_review') {
                    DB::table('medhoryn_deferred_messages')->insertOrIgnore([
                        'mailbox' => $mailbox, 'folder' => $folder, 'uid_validity' => $validity,
                        'uid' => $message['uid'], 'bytes' => strlen($message['header']) + strlen($message['body']),
                        'status' => 'direction_review', 'created_at' => now(), 'updated_at' => now(),
                    ]);
                    $counts['direction_review'] = ($counts['direction_review'] ?? 0) + 1;
                    $checkpoint->advance($mailbox, $folder, $validity, $message['uid']);
                    $monitor->progress($run, $counts['messages'], $counts);
                    continue;
                }
                $counts['records'] += $processor->process($mailbox.':'.$folder.':'.$validity.':'.$message['uid'], $message['header'], $message['body'], $actualDirection);
                $checkpoint->advance($mailbox, $folder, $validity, $message['uid']);
                $monitor->progress($run, ++$counts['messages'], $counts);
            }
            $checkpoint->advance($mailbox, $folder, $validity, $window['next_uid']);
            if ($window['next_uid'] >= $end) {
                $checkpoint->complete($mailbox, $folder, $validity);
            }
            $counts['uid_positions'] = max(0, $window['next_uid'] - $cursor);
            $monitor->progress($run, $counts['messages'], $counts);
            $monitor->finish($run, true, $counts);
            $this->info($window['complete'] ? 'Mailbox window complete; current end reached.' : 'Mailbox window complete.');

            return self::SUCCESS;
        } catch (\Throwable) {
            if ($run !== null) {
                $monitor->finish($run, false, $counts);
            }
            $this->error('Mailbox scan stopped; review configuration and message limits.');

            return self::FAILURE;
        } finally {
            $lock->release();
        }
    }
}
