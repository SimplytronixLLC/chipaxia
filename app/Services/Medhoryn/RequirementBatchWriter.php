<?php

namespace App\Services\Medhoryn;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class RequirementBatchWriter
{
    public function __construct(private ContactNormalizer $normalizer) {}

    /**
     * @param  array<int, array<int, mixed>>  $rows
     * @param  array<string, int>  $mapping
     * @return array{added: int, duplicates: int, unmatched: int, invalid: int}
     */
    public function write(int $importId, array $rows, array $mapping, string $sourceHash, int $firstRow): array
    {
        if (! isset($mapping['email'], $mapping['part_number']) || count($rows) > max(1, min(500, (int) config('medhoryn.batch_size', 250))) || ! preg_match('/^[a-f0-9]{64}$/', $sourceHash) || $firstRow < 1) {
            throw new InvalidArgumentException('Invalid historical requirement batch.');
        }

        return DB::transaction(function () use ($importId, $rows, $mapping, $sourceHash, $firstRow) {
            $import = DB::table('medhoryn_imports')->where('id', $importId)->lockForUpdate()->first();
            if (! $import || ! in_array($import->status, ['pending', 'processing'], true)) {
                throw new InvalidArgumentException('Import is not open.');
            }
            $added = $duplicates = $unmatched = $invalid = 0;
            foreach ($rows as $offset => $row) {
                $get = static fn (string $field): string => trim((string) ($row[$mapping[$field] ?? -1] ?? ''));
                $identity = $this->normalizer->normalize($get('email'));
                $part = $get('part_number');
                if (! $identity || $part === '' || mb_strlen($part) > 255) {
                    $invalid++;

                    continue;
                }
                $contactId = DB::table('medhoryn_contacts')->where('email', $identity['email'])->value('id');
                if (! $contactId) {
                    $unmatched++;

                    continue;
                }
                $quantity = $get('quantity');
                $date = $get('requirement_date');
                $parsedDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? explode('-', $date) : [];
                $record = [
                    'contact_id' => $contactId,
                    'import_id' => $importId,
                    'part_number' => $part,
                    'manufacturer' => mb_substr($get('manufacturer'), 0, 255) ?: null,
                    'quantity' => preg_match('/^[1-9]\d{0,14}$/', $quantity) ? $quantity : null,
                    'requirement_date' => $parsedDate && checkdate((int) $parsedDate[1], (int) $parsedDate[2], (int) $parsedDate[0]) ? $date : null,
                    'historical_status' => mb_substr($get('historical_status'), 0, 80) ?: null,
                    'remarks' => mb_substr($get('remarks'), 0, 10000) ?: null,
                    'source_reference' => mb_substr($get('source_reference'), 0, 255) ?: null,
                    'source_fingerprint' => hash('sha256', $sourceHash.':'.($firstRow + $offset)),
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
                foreach (['target_price_usd', 'quoted_price_usd'] as $field) {
                    $value = $get($field);
                    $currency = strtoupper($get('currency'));
                    $record[$field] = ($currency === '' || $currency === 'USD') && preg_match('/^\d{1,12}(\.\d{1,6})?$/', $value) ? $value : null;
                }
                $count = DB::table('medhoryn_requirements')->insertOrIgnore($record);
                $added += $count;
                $duplicates += 1 - $count;
            }

            return compact('added', 'duplicates', 'unmatched', 'invalid');
        });
    }
}
