<?php

namespace App\Services\Medhoryn;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class ContactBatchWriter
{
    public function __construct(private ContactNormalizer $normalizer) {}

    /**
     * @param  array<int, array<int, mixed>>  $rows
     * @param  array<string, int>  $mapping
     * @return array{inserted: int, rejected: int, duplicates: int}
     */
    public function write(int $importId, array $rows, array $mapping): array
    {
        if (! isset($mapping['email']) || count($rows) > max(1, min(500, (int) config('medhoryn.batch_size', 250)))) {
            throw new InvalidArgumentException('Invalid mapping or batch size.');
        }

        return DB::transaction(function () use ($importId, $rows, $mapping) {
            $import = DB::table('medhoryn_imports')->where('id', $importId)->lockForUpdate()->first();
            if (! $import || ! in_array($import->status, ['pending', 'processing'], true)) {
                throw new InvalidArgumentException('Import is not open.');
            }
            if ($import->processed + count($rows) > (int) config('medhoryn.max_import_rows', 10000)) {
                throw new InvalidArgumentException('Import row limit exceeded.');
            }
            $inserted = 0;
            $rejected = 0;
            $duplicates = 0;
            foreach ($rows as $row) {
                $contact = $this->normalizer->normalize((string) ($row[$mapping['email']] ?? ''));
                if (! $contact) {
                    $rejected++;

                    continue;
                }
                foreach (['name', 'company'] as $field) {
                    $contact[$field] = isset($mapping[$field]) ? mb_substr(trim((string) ($row[$mapping[$field]] ?? '')), 0, 255) : null;
                }
                $count = DB::table('medhoryn_contacts')->insertOrIgnore($contact + [
                    'medhoryn_import_id' => $importId,
                    'status' => 'unverified',
                    'outreach_eligible' => false,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $inserted += $count;
                $duplicates += 1 - $count;
            }
            DB::table('medhoryn_imports')->where('id', $importId)->update([
                'status' => 'processing',
                'processed' => $import->processed + count($rows),
                'accepted' => $import->accepted + $inserted,
                'rejected' => $import->rejected + $rejected,
                'updated_at' => now(),
            ]);

            return compact('inserted', 'rejected', 'duplicates');
        });
    }
}
