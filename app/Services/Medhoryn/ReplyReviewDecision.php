<?php

namespace App\Services\Medhoryn;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

final class ReplyReviewDecision
{
    public function __construct(private ContactEvidenceRecorder $evidence) {}

    public function decide(int $id, int $actor, string $decision): void
    {
        if (! config('medhoryn.enabled')) {
            throw new RuntimeException('MEDHORYN disabled.');
        }
        if (! in_array($decision, ['dismiss', 'unsubscribe', 'genuine_reply', 'confirmed_rfq', 'hard_bounce', 'confirmed_departure'], true)) {
            throw new InvalidArgumentException('Unsupported review decision.');
        }
        DB::transaction(function () use ($id, $actor, $decision) {
            $row = DB::table('medhoryn_reply_reviews')->where('id', $id)->lockForUpdate()->firstOrFail();
            if ($row->status !== 'pending') {
                throw new RuntimeException('Already reviewed.');
            }
            if ($decision !== 'dismiss') {
                $this->evidence->record((int) $row->contact_id, $decision, 'reply-review:'.$id, new DateTimeImmutable($row->occurred_at));
            }
            DB::table('medhoryn_reply_reviews')->where('id', $id)->update(['status' => $decision, 'updated_at' => now()]);
            DB::table('medhoryn_audit_events')->insert([
                'user_id' => $actor,
                'event' => 'reply_review_decided',
                'metadata' => json_encode(['review_id' => $id, 'decision' => $decision], JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }
}
