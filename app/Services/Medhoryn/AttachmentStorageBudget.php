<?php

namespace App\Services\Medhoryn;

use Illuminate\Support\Facades\DB;
use RuntimeException;

final class AttachmentStorageBudget
{
    /** @return array{registered_bytes: int, limit_bytes: int, registered_files: int} */
    public function usage(): array
    {
        $query = DB::table('medhoryn_attachment_inventory')->whereNotNull('storage_path');
        return [
            'registered_bytes' => (int) (clone $query)->sum('bytes'),
            'limit_bytes' => max(1048576, (int) config('medhoryn.attachment_storage_limit_bytes', 536870912)),
            'registered_files' => (int) $query->count(),
        ];
    }

    public function assertCapacity(int $bytes): void
    {
        $usage = $this->usage();
        if ($bytes < 0 || $bytes > $usage['limit_bytes'] - $usage['registered_bytes']) {
            throw new RuntimeException('Historical attachment storage budget reached.');
        }
    }
}
