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
    protected $signature = 'medhoryn:core-cycle';
    protected $description = 'Run a bounded review-only intelligence cycle';

    public function handle(OutreachPreparation $drafts, AdaptiveDecision $adaptive, ContactRecovery $recovery): int
    {
        if (!config('medhoryn.enabled') || config('medhoryn.outreach')) return self::FAILURE;
        $lock = Cache::lock('medhoryn:core-cycle', 900);
        if (!$lock->get()) return self::FAILURE;
        try {
            $cursor = (int) Cache::get('medhoryn:core-cursor', 0);
            $result = $drafts->run($cursor, 25);
            $decisions = $adaptive->run($cursor, 25);
            $replacements = $recovery->run($cursor, 25);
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
            Cache::forever('medhoryn:core-cursor', $next > $cursor ? $next : 0);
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
