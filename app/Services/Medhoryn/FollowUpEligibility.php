<?php
namespace App\Services\Medhoryn;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
final class FollowUpEligibility {
    // Read-only assessment. Never sends or records delivery evidence.
    public function assess(int $id): string {
        if (!config('medhoryn.enabled') || config('medhoryn.outreach')) return 'disabled';
        $c = DB::table('medhoryn_contacts')->where('id',$id)->first();
        if (!$c || $c->suppressed_at !== null || $c->status !== 'active' || !filter_var($c->email,FILTER_VALIDATE_EMAIL) || str_starts_with($c->email,'*')) return 'blocked';
        if (DB::table('medhoryn_contact_evidence')->where('contact_id',$id)->whereIn('kind',['unsubscribe','hard_bounce','confirmed_departure'])->exists()) return 'blocked';
        if (DB::table('medhoryn_reply_reviews')->where('contact_id',$id)->where('intent','suppression_review')->whereIn('status',['pending','unsubscribe'])->exists()) return 'blocked';
        $initial = DB::table('medhoryn_communication_ledger')->where('contact_id',$id)->where('kind','initial_delivered')->max('occurred_at');
        if (!$initial) return 'no_confirmed_delivery';
        if (DB::table('medhoryn_reply_reviews')->where('contact_id',$id)->where('occurred_at','>=',$initial)->exists() || DB::table('medhoryn_contact_evidence')->where('contact_id',$id)->where('occurred_at','>=',$initial)->whereIn('kind',['genuine_reply','confirmed_rfq','confirmed_order'])->exists()) return 'response_review';
        $follow = DB::table('medhoryn_communication_ledger')->where('contact_id',$id)->where('kind','followup_delivered')->where('occurred_at','>=',$initial);
        $count = (clone $follow)->count();
        if ($count >= 2) return 'limit_reached';
        $last = $follow->max('occurred_at') ?? $initial;
        return Carbon::parse($last)->addDays($count === 0 ? 7 : 14)->lte(now()) ? 'eligible_for_review' : 'waiting';
    }
}
