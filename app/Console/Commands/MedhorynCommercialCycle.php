<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class MedhorynCommercialCycle extends Command
{
    protected $signature = 'medhoryn:commercial-cycle {--batch=100}';
    protected $description = 'Revalidate approved commercial drafts without sending messages';

    public function handle(): int
    {
        if (!config('medhoryn.enabled') || config('medhoryn.outreach')) return self::FAILURE;
        $limit = filter_var($this->option('batch'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>250]]);
        if ($limit === false) return self::INVALID;
        $lock = Cache::lock('medhoryn:commercial-cycle', 900);
        if (!$lock->get()) return self::FAILURE;
        try {
            $cursor = (int) Cache::get('medhoryn:commercial-cursor', 0);
            $rows = DB::table('medhoryn_outreach_drafts')->where('status','approved')->where('id','>',$cursor)->orderBy('id')->limit($limit)->get(['id','contact_id']);
            $counts = ['reviewed'=>0,'blocked'=>0,'expired'=>0,'outreach'=>false];
            foreach ($rows as $row) {
                $result = DB::transaction(function () use ($row) {
                    $c = DB::table('medhoryn_contacts')->where('id',$row->contact_id)->lockForUpdate()->first();
                    $d = DB::table('medhoryn_outreach_drafts')->where('id',$row->id)->lockForUpdate()->first();
                    if (!$c || !$d || $d->status !== 'approved') return 'skipped';
                    $blocked = $c->suppressed_at !== null || !in_array($c->status,['active','domain_validated'],true)
                        || !filter_var($c->email,FILTER_VALIDATE_EMAIL) || str_starts_with($c->email,'*')
                        || DB::table('medhoryn_contact_evidence')->where('contact_id',$c->id)->whereIn('kind',['unsubscribe','hard_bounce','confirmed_departure'])->exists()
                        || DB::table('medhoryn_reply_reviews')->where('contact_id',$c->id)->where('intent','suppression_review')->whereIn('status',['pending','unsubscribe'])->exists();
                    $expired = !$d->review_due_at || \Illuminate\Support\Carbon::parse($d->review_due_at)->lte(now());
                    if (!$blocked && !$expired) return 'valid';
                    DB::table('medhoryn_outreach_drafts')->where('id',$d->id)->update(['status'=>$blocked?'blocked':'pending_review','review_due_at'=>null,'updated_at'=>now()]);
                    DB::table('medhoryn_audit_events')->insert(['user_id'=>null,'event'=>'commercial_automatic_review','metadata'=>json_encode(['draft_id'=>$d->id,'reason'=>$blocked?'blocked':'expired'],JSON_THROW_ON_ERROR),'created_at'=>now(),'updated_at'=>now()]);
                    return $blocked?'blocked':'expired';
                });
                $counts['reviewed']++;
                if (in_array($result,['blocked','expired'],true)) $counts[$result]++;
            }
            Cache::forever('medhoryn:commercial-cursor', $rows->count() < $limit ? 0 : (int)$rows->last()->id);
            $this->line(json_encode($counts,JSON_THROW_ON_ERROR));
            return self::SUCCESS;
        } finally { $lock->release(); }
    }
}
