<?php
namespace App\Console\Commands;

use App\Services\Medhoryn\AdaptiveDecision;
use App\Services\Medhoryn\ContactRecovery;
use App\Services\Medhoryn\OutreachPreparation;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class MedhorynCoreCycle extends Command
{
    protected $signature = 'medhoryn:core-cycle {--batch= : Contacts per execution (1-250)}';
    protected $description = 'Run a bounded review-only intelligence cycle';

    public function handle(OutreachPreparation $drafts, AdaptiveDecision $adaptive, ContactRecovery $recovery): int
    {
        if (!config('medhoryn.enabled') || config('medhoryn.outreach')) return self::FAILURE;
        $limit = filter_var($this->option('batch') ?? config('medhoryn_core.batch_size', 100), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 250]]);
        if ($limit === false) {
            $this->error('Batch size must be between 1 and 250.');
            return self::FAILURE;
        }
        $lock = Cache::lock('medhoryn:core-cycle', 900);
        if (!$lock->get()) return self::FAILURE;
        try {
            $result = DB::transaction(function () use ($drafts, $adaptive, $recovery, $limit) {
            DB::table('medhoryn_core_checkpoints')->insertOrIgnore(['worker'=>'core','cursor'=>0,'completed_scans'=>0,'created_at'=>now(),'updated_at'=>now()]);
            $checkpoint = DB::table('medhoryn_core_checkpoints')->where('worker','core')->lockForUpdate()->first();
            $cursor = (int) $checkpoint->cursor;
            if ($cursor > 0 && !DB::table('medhoryn_contacts')->where('id','>',$cursor)->exists()) $cursor = 0;
            $result = $drafts->run($cursor, $limit);
            $decisions = $adaptive->run($cursor, $limit);
            $replacements = $recovery->run($cursor, $limit);
            $peers = array_column($replacements['profiles'], null, 'contact_id');
            foreach ($decisions['profiles'] as $decision) {
                $id = $decision['contact_id'];
                DB::transaction(function () use ($id, $decision, $peers) {
                $previous = DB::table('medhoryn_core_decisions')->where('contact_id', $id)->lockForUpdate()->first();
                $encoded = json_encode($decision, JSON_THROW_ON_ERROR);
                if (!$previous || $previous->decision !== $encoded) {
                    DB::table('medhoryn_decision_history')->insert(['contact_id'=>$id,'decision'=>$encoded,'created_at'=>now()]);
                }
                DB::table('medhoryn_core_decisions')->updateOrInsert(['contact_id' => $id], [
                    'decision' => json_encode($decision, JSON_THROW_ON_ERROR),
                    'recovery' => json_encode($peers[$id] ?? [], JSON_THROW_ON_ERROR),
                    'updated_at' => now(),
                ]);
                });
            }
            $next = (int) $result['next_after_id'];
            $complete = !DB::table('medhoryn_contacts')->where('id','>',$next)->exists();
            $newCursor = $complete ? 0 : $next;
            DB::table('medhoryn_core_checkpoints')->where('worker','core')->update([
                'cursor'=>$newCursor,
                'completed_scans'=>(int) $checkpoint->completed_scans + ($complete && $result['profiles'] > 0 ? 1 : 0),
                'updated_at'=>now(),
            ]);
            return $result + ['cursor'=>$newCursor,'scan_complete'=>$complete,'batch_size'=>$limit];
            });
            Cache::forever('medhoryn:core-cursor', $result['cursor']);
            Cache::put('medhoryn:core-status', ['status'=>'complete','counts'=>$result,'at'=>now()->toIso8601String()], 86400);
            $this->line(json_encode($result, JSON_THROW_ON_ERROR));
            return self::SUCCESS;
        } catch (\Throwable) {
            Cache::put('medhoryn:core-status', ['status'=>'failed','at'=>now()->toIso8601String()], 86400);
            $this->error('Core cycle failed; cursor retained for retry.');
            return self::FAILURE;
        } finally { $lock->release(); }
    }
}
