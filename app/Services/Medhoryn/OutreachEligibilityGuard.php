<?php

namespace App\Services\Medhoryn;

use Illuminate\Support\Facades\DB;

final class OutreachEligibilityGuard
{
    public function reason(int $contactId): string
    {
        if (! config('medhoryn.enabled') || ! config('medhoryn.outreach')) {
            return 'outreach_disabled';
        }
        $contact = DB::table('medhoryn_contacts')->where('id', $contactId)->first();
        if ($contact === null) {
            return 'unknown_contact';
        }
        if ($contact->suppressed_at !== null || in_array($contact->status, ['unsubscribed', 'bounced', 'departed'], true)) {
            return 'suppressed_or_invalid';
        }
        if (DB::table('medhoryn_reply_reviews')->where('contact_id', $contactId)->where('intent', 'suppression_review')->where('status', 'pending')->exists()) {
            return 'pending_suppression_review';
        }
        if (DB::table('medhoryn_contact_evidence')->where('contact_id', $contactId)->where('kind', 'unsubscribe')->exists()) {
            return 'unsubscribe_evidence';
        }
        if (! $contact->outreach_eligible) {
            return 'authorization_required';
        }
        return 'sending_not_implemented';
    }
}
