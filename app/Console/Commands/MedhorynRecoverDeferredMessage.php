<?php

namespace App\Console\Commands;

use App\Services\Medhoryn\ReadOnlyMailbox;
use App\Services\Medhoryn\HistoricalDirectionDetector;
use App\Services\Medhoryn\HistoricalMessageProcessor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class MedhorynRecoverDeferredMessage extends Command
{
    protected $signature = 'medhoryn:recover-deferred';
    protected $description = 'Recover one eligible deferred historical message';

    public function handle(ReadOnlyMailbox $reader, HistoricalDirectionDetector $detector, HistoricalMessageProcessor $processor): int
    {
        if (! config('medhoryn.enabled') || ! config('medhoryn.historical_sync') || ! config('medhoryn.deferred_recovery_enabled')) {
            return self::SUCCESS;
        }
        $lock = Cache::lock('medhoryn:deferred-recovery', 900);
        if (! $lock->get()) {
            return self::SUCCESS;
        }
        try {
            $record = DB::table('medhoryn_deferred_messages')->where('status', 'oversized_review')
                ->where('bytes', '<=', (int) config('medhoryn.deferred_message_max_bytes'))
                ->where(fn ($q) => $q->whereNull('retry_at')->orWhere('retry_at', '<=', now()))
                ->orderBy('updated_at')->orderBy('id')->first();
            if ($record === null) {
                return self::SUCCESS;
            }
            try {
                $message = $reader->readDeferred($record->mailbox, $record->folder, (int) $record->uid_validity, (int) $record->uid);
                $direction = $detector->detect($message['header']);
                if ($direction !== 'direction_review') {
                    $processor->process($record->mailbox.':'.$record->folder.':'.$record->uid_validity.':'.$record->uid, $message['header'], $message['body'], $direction);
                }
                DB::table('medhoryn_deferred_messages')->where('id', $record->id)->update([
                    'status' => $direction === 'direction_review' ? 'direction_review' : 'recovered',
                    'attempts' => 0, 'retry_at' => null, 'updated_at' => now(),
                ]);
                return self::SUCCESS;
            } catch (\Throwable) {
                $attempts = (int) $record->attempts + 1;
                DB::table('medhoryn_deferred_messages')->where('id', $record->id)->update([
                    'status' => $attempts >= 3 ? 'failed_review' : 'oversized_review',
                    'attempts' => $attempts,
                    'retry_at' => $attempts >= 3 ? null : now()->addMinutes(15 * $attempts),
                    'updated_at' => now(),
                ]);
                return self::FAILURE;
            }
        } finally {
            $lock->release();
        }
    }
}
