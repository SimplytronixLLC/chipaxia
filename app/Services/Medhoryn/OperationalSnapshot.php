<?php
namespace App\Services\Medhoryn;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
final class OperationalSnapshot
{
    public function run(): array
    {
        $metrics = [];
        foreach (['requirements'=>'medhoryn_requirements','drafts'=>'medhoryn_outreach_drafts','rfq_candidates'=>'medhoryn_rfq_candidates','reply_reviews'=>'medhoryn_reply_reviews'] as $key=>$table) {
            $metrics[$key] = Schema::hasTable($table) ? DB::table($table)->count() : null;
        }
        $enabled = (bool) config('medhoryn.enabled');
        $outreach = (bool) config('medhoryn.outreach');
        $safe = $enabled && !$outreach;
        return ['metrics'=>$metrics,'worker'=>\Illuminate\Support\Facades\Cache::get('medhoryn:core-status'),'enabled'=>$enabled,'outreach'=>$outreach,
            'learning'=>app(LearningReadiness::class)->run(),
            'adaptive'=>$safe ? app(AdaptiveDecision::class)->run(0,25)['profiles'] : [],
            'recovery'=>$safe ? app(ContactRecovery::class)->run(0,25)['profiles'] : [],
            'sample_limit'=>25,'generated_at'=>now()->toIso8601String()];
    }
}
