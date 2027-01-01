<?php

namespace App\Services\Medhoryn;

use Illuminate\Support\Facades\DB;

final class RelationshipProfile
{
    /** @return array<string, mixed> */
    public function forContact(int $contactId): array
    {
        $messages = DB::table('medhoryn_mail_history')->where('contact_id', $contactId);
        $requirements = DB::table('medhoryn_requirements')->where('contact_id', $contactId);

        return [
            'contact_id' => $contactId,
            'inbound_messages' => (clone $messages)->where('direction', 'inbound')->count(),
            'outbound_messages' => (clone $messages)->where('direction', 'outbound')->count(),
            'last_correspondence' => (clone $messages)->max('occurred_at'),
            'historical_requirements' => (clone $requirements)->count(),
            'rfq_review_count' => (clone $messages)->where('classification', 'rfq_review')->count(),
            'quotation_review_count' => (clone $messages)->where('classification', 'quotation_review')->count(),
            'suppression_review_count' => (clone $messages)->where('classification', 'suppression_review')->count(),
            'outreach_eligible' => false,
        ];
    }
}
