<?php
namespace App\Services\Medhoryn;

use Illuminate\Support\Facades\DB;
use RuntimeException;

final class AdaptiveDecision
{
    public function __construct(private ContactIntelligence $intelligence) {}

    public function assess(array $profile, string $status, bool $suppressed, array $evidence): array
    {
        $blocked = $suppressed || $status === 'unsubscribed' || in_array('unsubscribe', $evidence, true);
        $unreliable = in_array($status, ['departed', 'bounced'], true) || count(array_intersect($evidence, ['hard_bounce', 'confirmed_departure'])) > 0;
        $rfq = in_array('confirmed_rfq', $evidence, true);
        $reply = in_array('genuine_reply', $evidence, true);
        $score = max(0, min(100, (int) $profile['history_score'] + ($rfq ? 25 : 0) + ($reply ? 10 : 0)));
        return ['contact_id' => $profile['contact_id'], 'commercial_score' => $score,
            'actionable_score' => ($blocked || $unreliable) ? 0 : $score,
            'action' => $blocked ? 'suppressed' : ($unreliable ? 'replacement_review' : ($rfq ? 'rfq_review' : ($reply ? 'engagement_review' : 'verify_contact'))),
            'outreach_allowed' => false, 'policy_version' => '1.0'];
    }

    public function run(int $afterId = 0, int $limit = 100): array
    {
        if (!config('medhoryn.enabled') || config('medhoryn.outreach')) {
            throw new RuntimeException('Adaptive decisions require enabled engine and disabled outreach.');
        }
        $batch = $this->intelligence->run($afterId, $limit);
        $results = [];
        foreach ($batch['profiles'] as $profile) {
            $id = $profile['contact_id'];
            $contact = DB::table('medhoryn_contacts')->where('id', $id)->first();
            if (!$contact) continue;
            $evidence = DB::table('medhoryn_contact_evidence')->where('contact_id', $id)->whereIn('kind', ['unsubscribe','hard_bounce','confirmed_departure','confirmed_rfq','genuine_reply'])->distinct()->pluck('kind')->all();
            $pending = DB::table('medhoryn_reply_reviews')->where('contact_id', $id)->where('intent', 'suppression_review')->whereIn('status', ['pending','unsubscribe'])->exists();
            $results[] = $this->assess($profile, $contact->status, $pending || $contact->suppressed_at !== null, $evidence);
        }
        return ['profiles' => $results, 'next_after_id' => $batch['next_after_id']];
    }
}
