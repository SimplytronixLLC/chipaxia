<?php

namespace App\Services\Medhoryn;

use Illuminate\Support\Facades\DB;

final class ContactIntelligence
{
    public function run(int $afterId = 0, int $limit = 100): array
    {
        $contacts = DB::table('medhoryn_contacts')->where('id', '>', max(0, $afterId))->orderBy('id')->limit(max(1, min(250, $limit)))->get();
        $history = DB::table('medhoryn_requirements')->whereIn('contact_id', $contacts->pluck('id'))->groupBy('contact_id')->select('contact_id')->selectRaw('COUNT(*) as records, COUNT(DISTINCT part_number) as parts, MAX(requirement_date) as last_date')->selectRaw("SUM(CASE WHEN UPPER(historical_status) = 'COMPLETED' THEN 1 ELSE 0 END) as completed")->get()->keyBy('contact_id');
        $profiles = [];
        foreach ($contacts as $contact) {
            $h = $history->get($contact->id);
            $records = (int) ($h->records ?? 0);
            $completed = (int) ($h->completed ?? 0);
            $validated = $contact->status === 'domain_validated';
            $suppressed = $contact->suppressed_at !== null;
            $score = $suppressed ? 0 : min(100, ($validated ? 20 : 0) + min(30, $records * 10) + min(30, $completed * 15) + (filled($contact->company) ? 10 : 0));
            $profiles[] = ['contact_id' => $contact->id, 'history_score' => $score, 'records' => $records, 'distinct_parts' => (int) ($h->parts ?? 0), 'completed' => $completed, 'last_historical_date' => $h->last_date ?? null, 'current_intent' => 'unknown', 'next_action' => $suppressed ? 'suppressed' : ($validated ? 'review_contact_activity' : 'validate_contact'), 'outreach_allowed' => false];
        }
        return ['profiles' => $profiles, 'next_after_id' => $contacts->last()?->id, 'count' => count($profiles)];
    }
}
