<?php

namespace App\Services\Medhoryn;

use Illuminate\Support\Facades\DB;

final class HistoricalAttachmentInventory
{
    /** @param list<array{name: string, content: string}> $attachments */
    public function record(int $contactId, string $source, array $attachments): void
    {
        foreach ($attachments as $attachment) {
            $extension = strtolower(pathinfo($attachment['name'], PATHINFO_EXTENSION));
            DB::table('medhoryn_attachment_inventory')->insertOrIgnore([
                'contact_id' => $contactId,
                'fingerprint' => hash('sha256', $contactId.':'.$source.':'.$attachment['name'].':'.hash('sha256', $attachment['content'])),
                'filename' => mb_substr($attachment['name'], 0, 255),
                'bytes' => strlen($attachment['content']),
                'status' => in_array($extension, ['csv', 'xls', 'xlsx', 'pdf'], true) ? 'extraction_pending' : 'unsupported',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
