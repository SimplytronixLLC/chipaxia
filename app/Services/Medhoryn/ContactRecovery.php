<?php

namespace App\Services\Medhoryn;

use Illuminate\Support\Facades\DB;
use RuntimeException;

final class ContactRecovery
{
    public function run(int $afterId = 0, int $limit = 100): array
    {
        if (!config('medhoryn.enabled') || config('medhoryn.outreach')) {
            throw new RuntimeException('Recovery requires enabled engine and disabled outreach.');
        }
        $contacts = DB::table('medhoryn_contacts')->where('id', '>', $afterId)
            ->orderBy('id')->limit(max(1, min(500, $limit)))->get();
        $results = [];
        foreach ($contacts as $contact) {
            $blocked = $this->suppressed((int) $contact->id) || $contact->suppressed_at !== null || $contact->status === 'unsubscribed';
            $action = match (true) {
                $blocked => 'suppressed',
                in_array($contact->status, ['departed', 'bounced'], true) => 'replacement_review',
                $contact->status === 'active' => 'retain',
                default => 'verify_contact',
            };
            $candidates = [];
            if ($action === 'replacement_review' && $contact->domain && !in_array(strtolower($contact->domain), ['gmail.com','outlook.com','hotmail.com','yahoo.com','icloud.com','aol.com','live.com','proton.me','protonmail.com'], true)) {
                $peers = DB::table('medhoryn_contacts')->where('domain', $contact->domain)
                    ->where('id', '<>', $contact->id)->whereNull('suppressed_at')
                    ->whereIn('status', ['active','domain_validated'])->orderBy('id')->limit(50)->get();
                foreach ($peers as $peer) {
                    if (!$this->suppressed((int) $peer->id)) {
                        $candidates[] = ['contact_id' => $peer->id, 'status' => $peer->status, 'review_required' => true];
                    }
                }
            }
            $results[] = ['contact_id' => $contact->id, 'action' => $action,
                'candidates' => $candidates, 'outreach_allowed' => false,
                'discovery_required' => $action === 'replacement_review' && !$candidates];
        }
        return ['profiles' => $results, 'next_after_id' => $contacts->last()?->id ?? $afterId];
    }

    private function suppressed(int $id): bool
    {
        return DB::table('medhoryn_contact_evidence')->where('contact_id', $id)->where('kind', 'unsubscribe')->exists()
            || DB::table('medhoryn_reply_reviews')->where('contact_id', $id)->where('intent', 'suppression_review')->whereIn('status', ['pending','unsubscribe'])->exists();
    }
}
