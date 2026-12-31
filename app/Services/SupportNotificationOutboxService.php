<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class SupportNotificationOutboxService
{
    public function enqueue(int $eventId): void
    {
        DB::table('support_notification_outbox')
            ->insertOrIgnore([
                'support_ticket_event_id' => $eventId,
                'status' => 'pending',
                'attempts' => 0,
                'available_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
    }

    /** @return array<int, int> */
    public function pendingIds(int $limit = 25): array
    {
        return DB::table('support_notification_outbox')
            ->where('status', 'pending')
            ->where(function ($query) {
                $query->whereNull('available_at')
                    ->orWhere('available_at', '<=', now());
            })
            ->orderBy('id')
            ->limit(max(1, min($limit, 100)))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function claim(int $id): bool
    {
        return DB::table('support_notification_outbox')
            ->where('id', $id)
            ->where('status', 'pending')
            ->where(function ($query) {
                $query->whereNull('available_at')
                    ->orWhere('available_at', '<=', now());
            })
            ->update([
                'status' => 'processing',
                'attempts' => DB::raw('attempts + 1'),
                'claimed_at' => now(),
                'updated_at' => now(),
            ]) === 1;
    }

    public function complete(int $id): bool
    {
        return DB::table('support_notification_outbox')
            ->where('id', $id)
            ->where('status', 'processing')
            ->update([
                'status' => 'completed',
                'completed_at' => now(),
                'error_code' => null,
                'updated_at' => now(),
            ]) === 1;
    }

    public function fail(
        int $id,
        string $errorCode = 'processing_failure'
    ): bool {
        return DB::table('support_notification_outbox')
            ->where('id', $id)
            ->where('status', 'processing')
            ->update([
                'status' => 'failed',
                'error_code' => $errorCode,
                'updated_at' => now(),
            ]) === 1;
    }

    public function markInterrupted(
        int $minutes = 60
    ): int {
        return DB::table('support_notification_outbox')
            ->where('status', 'processing')
            ->whereNotNull('claimed_at')
            ->where(
                'claimed_at',
                '<=',
                now()->subMinutes(max(60, $minutes))
            )
            ->update([
                'status' => 'uncertain',
                'error_code' => 'processing_interrupted',
                'updated_at' => now(),
            ]);
    }

    /** @return array{pending: int, processing: int, completed: int, failed: int, uncertain: int} */
    public function summary(): array
    {
        $counts = DB::table('support_notification_outbox')
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return [
            'pending' => (int) ($counts['pending'] ?? 0),
            'processing' => (int) ($counts['processing'] ?? 0),
            'completed' => (int) ($counts['completed'] ?? 0),
            'failed' => (int) ($counts['failed'] ?? 0),
            'uncertain' => (int) ($counts['uncertain'] ?? 0),
        ];
    }
}
