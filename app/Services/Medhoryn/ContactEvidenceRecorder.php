<?php

namespace App\Services\Medhoryn;

use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class ContactEvidenceRecorder
{
    public function __construct(private ContactLifecycle $lifecycle) {}

    public function record(int $contactId, string $kind, string $source, DateTimeInterface $occurredAt): ?string
    {
        if (! in_array($kind, ['genuine_reply', 'confirmed_order', 'confirmed_rfq', 'hard_bounce', 'confirmed_departure', 'unsubscribe'], true) || $source === '') {
            throw new InvalidArgumentException('Invalid contact evidence.');
        }

        return DB::transaction(function () use ($contactId, $kind, $source, $occurredAt) {
            DB::table('medhoryn_contacts')->where('id', $contactId)->lockForUpdate()->firstOrFail();
            DB::table('medhoryn_contact_evidence')->insertOrIgnore([
                'contact_id' => $contactId, 'kind' => $kind, 'source_fingerprint' => hash('sha256', $contactId.':'.$kind.':'.$source),
                'occurred_at' => $occurredAt, 'created_at' => now(), 'updated_at' => now(),
            ]);

            return $this->lifecycle->refresh($contactId);
        });
    }
}
