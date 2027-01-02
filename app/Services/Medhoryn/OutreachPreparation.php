<?php
namespace App\Services\Medhoryn;

use Illuminate\Support\Facades\DB;
use RuntimeException;

final class OutreachPreparation
{
    public function __construct(private ContactIntelligence $intelligence) {}

    public function run(int $afterId = 0, int $limit = 100): array
    {
        if (!config('medhoryn.enabled') || config('medhoryn.outreach')) {
            throw new RuntimeException('Preparation requires enabled engine and disabled outreach.');
        }
        $batch = $this->intelligence->run($afterId, $limit);
        $counts = ['profiles'=>0,'drafts_created'=>0,'blocked'=>0,'existing'=>0];
        foreach ($batch['profiles'] as $profile) {
            DB::transaction(function () use ($profile, &$counts) {
                $id = $profile['contact_id'];
                $contact = DB::table('medhoryn_contacts')->where('id',$id)->lockForUpdate()->first();
                if (!$contact) return;
                $blocked = $contact->suppressed_at !== null || !in_array($contact->status,['active','domain_validated'],true)
                    || DB::table('medhoryn_contact_evidence')->where('contact_id',$id)->where('kind','unsubscribe')->exists()
                    || DB::table('medhoryn_reply_reviews')->where('contact_id',$id)->where('intent','suppression_review')->where('status','pending')->exists();
                $segment = $blocked ? 'blocked' : ($profile['completed'] > 0 ? 'historical_buyer' : ($profile['records'] > 0 ? 'historical_prospect' : 'unverified_prospect'));
                DB::table('medhoryn_intelligence_profiles')->upsert([['contact_id'=>$id,'history_score'=>$blocked?0:$profile['history_score'],'segment'=>$segment,'profile'=>json_encode($profile,JSON_THROW_ON_ERROR),'created_at'=>now(),'updated_at'=>now()]],['contact_id'],['history_score','segment','profile','updated_at']);
                $counts['profiles']++;
                if ($blocked) {
                    DB::table('medhoryn_outreach_drafts')->where('contact_id',$id)->update(['status'=>'blocked','updated_at'=>now()]);
                    $counts['blocked']++; return;
                }
                if (DB::table('medhoryn_outreach_drafts')->where('contact_id',$id)->exists()) { $counts['existing']++; return; }
                $parts = DB::table('medhoryn_requirements')->where('contact_id',$id)->orderByDesc('requirement_date')->orderByDesc('id')->limit(10)->pluck('part_number')->filter(fn($p)=>is_string($p)&&preg_match('/^[A-Za-z0-9][A-Za-z0-9._+\/\-]{0,79}$/D',$p))->unique()->take(3)->implode(', ');
                $body = "Hello,\n\nI am reaching out from Chipaxia regarding semiconductor sourcing.\n\n";
                if ($parts !== '') $body .= "If components such as {$parts} are relevant to your current purchasing needs, we would be happy to review availability.\n\n";
                $body .= "If you have any current requirements, please share the part numbers, quantities and required delivery dates. If you prefer not to receive further messages, please let us know.\n\nRegards,\nChipaxia";
                $counts['drafts_created'] += DB::table('medhoryn_outreach_drafts')->insertOrIgnore(['contact_id'=>$id,'subject'=>'Semiconductor sourcing requirements','body'=>$body,'status'=>'pending_review','created_at'=>now(),'updated_at'=>now()]);
            });
        }
        return $counts + ['next_after_id'=>$batch['next_after_id']];
    }
}
