<?php

namespace App\Services\Medhoryn;

use Illuminate\Support\Facades\DB;
use RuntimeException;

final class HistoricalRequirementReview
{
    public function decide(int $rowId, int $reviewerId, bool $approve): void
    {
        if (! config('medhoryn.enabled')) {
            throw new RuntimeException('MEDHORYN is disabled.');
        }
        DB::transaction(function () use ($rowId, $reviewerId, $approve) {
            $row = DB::table('medhoryn_attachment_rows')->where('id', $rowId)->lockForUpdate()->firstOrFail();
            if ($row->status !== 'review_required') {
                throw new RuntimeException('Row already reviewed.');
            }
            $attachment = DB::table('medhoryn_attachment_inventory')->where('id', $row->attachment_id)->firstOrFail();
            if ($approve) {
                DB::table('medhoryn_requirements')->insertOrIgnore([
                    'contact_id' => $attachment->contact_id,
                    'part_number' => $row->part_number,
                    'manufacturer' => $row->manufacturer,
                    'quantity' => $row->quantity,
                    'requirement_date' => $row->requirement_date,
                    'target_price_usd' => $row->target_price_usd,
                    'quoted_price_usd' => $row->quoted_price_usd,
                    'historical_status' => 'reviewed_attachment',
                    'source_reference' => 'attachment:'.$attachment->id.':row:'.$rowId,
                    'source_fingerprint' => hash('sha256', 'attachment-row:'.$rowId.':'.$attachment->fingerprint),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            DB::table('medhoryn_attachment_rows')->where('id', $rowId)->update([
                'status' => $approve ? 'approved' : 'rejected',
                'updated_at' => now(),
            ]);
            DB::table('medhoryn_audit_events')->insert([
                'user_id' => $reviewerId,
                'event' => $approve ? 'historical_requirement_approved' : 'historical_requirement_rejected',
                'metadata' => json_encode(['attachment_id' => $attachment->id, 'row_id' => $rowId], JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }
}
