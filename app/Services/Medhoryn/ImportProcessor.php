<?php

namespace App\Services\Medhoryn;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class ImportProcessor
{
    public function __construct(private SpreadsheetReader $reader, private ContactBatchWriter $contacts, private RequirementBatchWriter $requirements) {}

    public function step(int $id): bool
    {
        if (! config('medhoryn.enabled')) {
            return false;
        }
        $snapshot = DB::table('medhoryn_imports')->where('id', $id)->first();
        if (! $snapshot || ! in_array($snapshot->status, ['pending', 'processing'], true)) {
            return false;
        }
        if (! $snapshot->storage_path || ! str_starts_with($snapshot->storage_path, 'medhoryn/imports/')) {
            throw new RuntimeException('Missing private import file.');
        }
        $path = Storage::disk('local')->path($snapshot->storage_path);
        $hash = is_file($path) ? hash_file('sha256', $path) : false;
        if ($hash === false || ! hash_equals((string) $snapshot->source_hash, $hash)) {
            throw new RuntimeException('Import file missing or changed.');
        }
        $mapping = json_decode($snapshot->mapping, true, 512, JSON_THROW_ON_ERROR);
        $size = max(1, min(500, (int) config('medhoryn.batch_size', 250)));
        $result = $this->reader->read($path, (int) $snapshot->next_row, $size);
        $headerRow = (int) $snapshot->next_row - (int) $snapshot->processed - 1;
        $headers = $this->reader->read($path, $headerRow, 1)['rows'][0];

        return DB::transaction(function () use ($id, $snapshot, $mapping, $result, $headers) {
            $run = DB::table('medhoryn_imports')->where('id', $id)->lockForUpdate()->first();
            if (! $run || ! in_array($run->status, ['pending', 'processing'], true) || $run->next_row !== $snapshot->next_row) {
                return false;
            }
            $rows = $result['rows'];
            if ($rows) {
                $this->contacts->write($id, $rows, $mapping);
                foreach ($rows as $offset => $row) {
                    $identity = (new ContactNormalizer)->normalize((string) ($row[$mapping['email']] ?? ''));
                    $contactId = $identity ? DB::table('medhoryn_contacts')->where('email', $identity['email'])->value('id') : null;
                    DB::table('medhoryn_source_rows')->insertOrIgnore([
                        'import_id' => $id,
                        'contact_id' => $contactId,
                        'row_number' => (int) $run->next_row + $offset,
                        'payload' => json_encode(['headers' => $headers, 'values' => $row], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                        'created_at' => now(),
                    ]);
                }
                if (isset($mapping['part_number'])) {
                    $counts = $this->requirements->write($id, $rows, $mapping, $run->source_hash, (int) $run->next_row);
                }
            }
            $next = $run->next_row + count($rows);
            $done = ! $rows || $next > $result['total_rows'];
            DB::table('medhoryn_imports')->where('id', $id)->update([
                'next_row' => $next,
                'status' => $done ? 'completed' : 'processing',
                'requirements_added' => $run->requirements_added + ($counts['added'] ?? 0),
                'requirements_unmatched' => $run->requirements_unmatched + ($counts['unmatched'] ?? 0),
                'requirements_invalid' => $run->requirements_invalid + ($counts['invalid'] ?? 0),
                'requirements_duplicates' => $run->requirements_duplicates + ($counts['duplicates'] ?? 0),
                'updated_at' => now(),
            ]);

            return true;
        });
    }
}
