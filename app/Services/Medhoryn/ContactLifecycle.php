<?php

namespace App\Services\Medhoryn;

use Illuminate\Support\Facades\DB;

final class ContactLifecycle
{
    public function refresh(int $id): ?string
    {
        return DB::transaction(function () use ($id) {
            $contact = DB::table('medhoryn_contacts')->where('id', $id)->lockForUpdate()->first();
            if (! $contact) {
                return null;
            }
            $evidence = DB::table('medhoryn_contact_evidence')->where('contact_id', $id);
            $unsubscribed = $contact->suppressed_at !== null || $contact->status === 'unsubscribed' || (clone $evidence)->where('kind', 'unsubscribe')->exists();
            $latest = (clone $evidence)->whereIn('kind', ['genuine_reply', 'confirmed_order', 'confirmed_rfq', 'hard_bounce', 'confirmed_departure'])->orderByDesc('occurred_at')->orderByDesc('id')->first();
            $domain = DB::table('medhoryn_domain_checks')->where('domain', $contact->domain)->where('retry_at', '>', now())->value('outcome');
            $status = match (true) {
                $unsubscribed => 'unsubscribed',
                $latest?->kind === 'hard_bounce' => 'bounced',
                $latest?->kind === 'confirmed_departure' => 'departed',
                in_array($latest?->kind, ['genuine_reply', 'confirmed_order', 'confirmed_rfq'], true) => 'active',
                in_array($contact->status, ['bounced', 'departed', 'unresponsive', 'active'], true) => $contact->status,
                in_array($domain, ['mx_present', 'implicit_mx'], true) => 'domain_validated',
                default => 'unverified',
            };
            DB::table('medhoryn_contacts')->where('id', $id)->update([
                'status' => $status, 'outreach_eligible' => false,
                'suppressed_at' => $unsubscribed ? ($contact->suppressed_at ?? now()) : null,
                'updated_at' => now(),
            ]);

            if (in_array($status, ['unsubscribed', 'bounced', 'departed'], true) && \Illuminate\Support\Facades\Schema::hasTable('medhoryn_outreach_drafts')) {
                DB::table('medhoryn_outreach_drafts')->where('contact_id', $id)->update(['status' => 'blocked', 'updated_at' => now()]);
            }

            return $status;
        });
    }
}
