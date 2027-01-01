<?php

namespace App\Services\Medhoryn;

use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class ReplyReviewQueue
{
    public function __construct(private ReplyIntentClassifier $classifier) {}

    public function stage(int $contactId, string $source, string $text, DateTimeInterface $occurredAt): void
    {
        if (! config('medhoryn.enabled')) {
            return;
        }
        if ($source === '') {
            throw new InvalidArgumentException('Missing reply source.');
        }
        $intent = $this->classifier->classify($text)['intent'];
        DB::table('medhoryn_reply_reviews')->insertOrIgnore([
            'contact_id' => $contactId,
            'source_fingerprint' => hash('sha256', $contactId.':'.$source),
            'intent' => $intent,
            'evidence_excerpt' => config('medhoryn.reply_excerpt_enabled', false) ? mb_substr($text, 0, 2000) : null,
            'status' => 'pending',
            'occurred_at' => $occurredAt,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
