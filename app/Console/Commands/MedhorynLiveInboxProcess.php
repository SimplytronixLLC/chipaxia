<?php

namespace App\Console\Commands;

use App\Services\Medhoryn\InboundMessage;
use App\Services\Medhoryn\LivePlainMessage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class MedhorynLiveInboxProcess extends Command
{
    protected $signature = 'medhoryn:live-inbox-process {--limit=20}';

    protected $description = 'Stage plain-text inbox messages for human review; never send mail';

    public function handle(LivePlainMessage $decoder, InboundMessage $inbound): int
    {
        if (! config('medhoryn.enabled') || config('medhoryn.outreach') || ! config('medhoryn_live.enabled')) {
            return self::FAILURE;
        }
        $lock = Cache::lock('medhoryn:live-inbox-process', 900);
        if (! $lock->get()) {
            return self::FAILURE;
        }
        $counts = ['staged' => 0, 'manual_review' => 0, 'failed' => 0];
        try {
            $ids = DB::table('medhoryn_live_messages')->where('status', 'pending_review')->orderBy('id')->limit(max(1, min(50, (int) $this->option('limit'))))->pluck('id');
            foreach ($ids as $id) {
                try {
                    $status = DB::transaction(function () use ($id, $decoder, $inbound) {
                        $row = DB::table('medhoryn_live_messages')->where('id', $id)->lockForUpdate()->first();
                        if (! $row || $row->status !== 'pending_review') {
                            return null;
                        }
                        $raw = Crypt::decryptString($row->encrypted_message);
                        try {
                            $message = $decoder->decode($raw);
                        } catch (RuntimeException) {
                            DB::table('medhoryn_live_messages')->where('id', $id)->update(['status' => 'manual_review', 'updated_at' => now()]);

                            return 'manual_review';
                        }
                        $source = 'live:'.$row->mailbox.':'.$row->uid_validity.':'.$row->uid;
                        $result = $inbound->process($source, $message['sender'], $message['body']);
                        $status = in_array($result['status'], ['staged', 'duplicate'], true) ? 'staged' : 'manual_review';
                        DB::table('medhoryn_live_messages')->where('id', $id)->update(['status' => $status, 'updated_at' => now()]);

                        return $status;
                    });
                    if ($status !== null) {
                        $counts[$status]++;
                    }
                } catch (\Throwable) {
                    $counts['failed']++;
                }
            }
        } finally {
            $lock->release();
        }
        $this->line(json_encode($counts, JSON_THROW_ON_ERROR));

        return $counts['failed'] ? self::FAILURE : self::SUCCESS;
    }
}
