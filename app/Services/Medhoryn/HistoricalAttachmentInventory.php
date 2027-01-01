<?php

namespace App\Services\Medhoryn;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class HistoricalAttachmentInventory
{
    /** @param list<array{name: string, content: string}> $attachments */
    public function record(int $contactId, string $source, array $attachments): void
    {
        foreach ($attachments as $attachment) {
            $extension = strtolower(pathinfo($attachment['name'], PATHINFO_EXTENSION));
            $fingerprint = hash('sha256', $contactId.':'.$source.':'.$attachment['name'].':'.hash('sha256', $attachment['content']));
            DB::table('medhoryn_attachment_inventory')->insertOrIgnore([
                'contact_id' => $contactId,
                'fingerprint' => $fingerprint,
                'filename' => mb_substr($attachment['name'], 0, 255),
                'bytes' => strlen($attachment['content']),
                'status' => in_array($extension, ['csv', 'xls', 'xlsx', 'pdf'], true) ? 'extraction_pending' : 'unsupported',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            if (! in_array($extension, ['csv', 'xls', 'xlsx', 'pdf'], true)) {
                continue;
            }
            $record = DB::table('medhoryn_attachment_inventory')->where('fingerprint', $fingerprint)->first();
            if ($record === null || $record->status !== 'extraction_pending') {
                continue;
            }
            $path = 'medhoryn/attachments/'.$fingerprint;
            (new AttachmentStorageBudget)->assertCapacity(strlen($attachment['content']));
            if (! Storage::disk('local')->put($path, $attachment['content'])) {
                throw new RuntimeException('Private attachment storage failed.');
            }
            DB::table('medhoryn_attachment_inventory')->where('id', $record->id)->update([
                'storage_path' => $path,
                'content_sha256' => hash('sha256', $attachment['content']),
                'status' => $extension === 'pdf' ? 'pdf_queued' : 'queued',
                'updated_at' => now(),
            ]);
        }
    }
}
