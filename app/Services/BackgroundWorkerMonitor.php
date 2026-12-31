<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

final class BackgroundWorkerMonitor
{
    public function start(string $worker, ?int $total = null): int
    {
        return DB::table('background_worker_runs')->insertGetId([
            'worker' => $worker, 'status' => 'running', 'total' => $total,
            'started_at' => now(), 'heartbeat_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @param array<string, mixed> $counts */
    public function progress(int $id, int $processed, array $counts = []): void
    {
        DB::table('background_worker_runs')->where('id', $id)->where('status', 'running')->update([
            'processed' => max(0, $processed), 'result' => $this->counts($counts), 'heartbeat_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @param array<string, mixed> $counts */
    public function finish(int $id, bool $success, array $counts = []): void
    {
        DB::table('background_worker_runs')->where('id', $id)->where('status', 'running')->update([
            'status' => $success ? 'completed' : 'failed', 'result' => $this->counts($counts),
            'failure_code' => $success ? null : 'worker_failed', 'heartbeat_at' => now(), 'finished_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @param array<string, mixed> $counts */
    private function counts(array $counts): string
    {
        return json_encode(array_filter($counts, static fn ($v) => is_int($v) && $v >= 0), JSON_THROW_ON_ERROR);
    }
}
