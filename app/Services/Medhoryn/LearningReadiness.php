<?php
namespace App\Services\Medhoryn;

use Illuminate\Support\Facades\DB;

final class LearningReadiness
{
    public function run(): array
    {
        $labels = ['unsubscribe','genuine_reply','confirmed_rfq','hard_bounce','confirmed_departure'];
        $counts = DB::table('medhoryn_reply_reviews')->whereIn('status',$labels)->whereNotNull('evidence_excerpt')->where('evidence_excerpt','<>','')->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total','status');
        $coverage = [];
        foreach ($labels as $label) {
            $coverage[$label] = (int) ($counts[$label] ?? 0);
        }
        $enabled = (bool) config('medhoryn.enabled') && (bool) config('medhoryn.reply_excerpt_enabled',false);
        return ['authorized'=>$enabled,'reviewed_examples'=>$coverage,'minimum_per_label'=>20,'ready_for_evaluation'=>$enabled && min($coverage)>=20,'promotion_allowed'=>false,'outreach_allowed'=>false];
    }
}
