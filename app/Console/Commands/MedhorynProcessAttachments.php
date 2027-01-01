<?php

namespace App\Console\Commands;

use App\Services\Medhoryn\AttachmentRowExtractor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class MedhorynProcessAttachments extends Command
{
    protected $signature = 'medhoryn:process-attachments';

    protected $description = 'Extract one bounded historical spreadsheet batch';

    public function handle(AttachmentRowExtractor $extractor): int
    {
        if (! config('medhoryn.enabled') || ! config('medhoryn.historical_sync')) {
            return self::SUCCESS;
        }
        $lock = Cache::lock('medhoryn:attachments', 600);
        if (! $lock->get()) {
            return self::SUCCESS;
        }
        try {
            $record = DB::table('medhoryn_attachment_inventory')
                ->where('status', 'queued')
                ->where(fn ($query) => $query->whereNull('retry_at')->orWhere('retry_at', '<=', now()))
                ->orderBy('updated_at')->orderBy('id')->first();
            if ($record === null) {
                return self::SUCCESS;
            }
            try {
                $path = (string) $record->storage_path;
                if (! preg_match('#^medhoryn/attachments/[a-f0-9]{64}$#D', $path)) {
                    throw new RuntimeException('Invalid attachment path.');
                }
                $content = Storage::disk('local')->get($path);
                $limit = config('medhoryn.deferred_recovery_enabled') ? max(2097152, min(8388608, (int) config('medhoryn.deferred_message_max_bytes'))) : 2097152;
                if (! is_string($content) || strlen($content) !== (int) $record->bytes || strlen($content) > $limit) {
                    throw new RuntimeException('Attachment unavailable or exceeds limit.');
                }
                if (! is_string($record->content_sha256) || ! hash_equals($record->content_sha256, hash('sha256', $content))) {
                    throw new RuntimeException('Attachment digest missing or mismatched.');
                }
                DB::transaction(function () use ($record, $extractor, $content) {
                    $status = $extractor->extract((int) $record->id, $content, (int) $record->next_row);
                    DB::table('medhoryn_attachment_inventory')->where('id', $record->id)->update([
                        'status' => $status === 'partial_review' ? 'queued' : $status,
                        'next_row' => (int) $record->next_row + 100,
                        'attempts' => 0,
                        'retry_at' => null,
                        'updated_at' => now(),
                    ]);
                });
            } catch (\Throwable) {
                $attempts = (int) $record->attempts + 1;
                DB::table('medhoryn_attachment_inventory')->where('id', $record->id)->update([
                    'attempts' => $attempts,
                    'status' => $attempts >= 3 ? 'extraction_failed' : 'queued',
                    'retry_at' => $attempts >= 3 ? null : now()->addMinutes(15 * $attempts),
                    'updated_at' => now(),
                ]);
                $this->error('Attachment batch failed; retry policy applied.');

                return self::FAILURE;
            }

            return self::SUCCESS;
        } finally {
            $lock->release();
        }
    }
}
