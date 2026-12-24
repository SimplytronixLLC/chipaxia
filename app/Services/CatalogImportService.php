<?php

namespace App\Services;

use App\Models\Part;
use App\Models\Replacement;
use App\Models\StockOffer;
use App\Support\SqlDumpReader;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;
use Illuminate\Support\Str;
use RuntimeException;
use SplFileObject;

class CatalogImportService
{
    /**
     * @return array{imported: int, skipped: int, errors: array<int, string>}
     */
    public function importCsv(string $type, string $fullPath, int $chunkSize = 500): array
    {
        if (! is_file($fullPath)) {
            throw new RuntimeException("Upload file not found at {$fullPath}");
        }

        $file = new SplFileObject($fullPath, 'r');
        $file->setFlags(SplFileObject::READ_CSV | SplFileObject::SKIP_EMPTY | SplFileObject::DROP_NEW_LINE);
        // Quotes are escaped by doubling them; backslashes are ordinary text.
        $file->setCsvControl(',', '"', '');

        return $this->importRows($type, $this->csvRows($file), $chunkSize);
    }

    /**
     * Import parts straight from a database dump of Simplytronix's cached_products table.
     *
     * @return array{imported: int, skipped: int, errors: array<int, string>}
     */
    public function importSqlDump(string $fullPath, ?int $limit = null, int $chunkSize = 500): array
    {
        if (! is_file($fullPath)) {
            throw new RuntimeException("Upload file not found at {$fullPath}");
        }

        $rows = LazyCollection::make(fn () => yield from SqlDumpReader::rows($fullPath, 'cached_products'))
            ->map(function (array $row) {
                $row = array_map(fn ($v) => trim((string) $v), $row);
                $row['lifecycle_status'] ??= $this->lifecycleFrom($row['raw_data'] ?? '');

                return $row;
            });

        return $this->importRows('parts', $limit ? $rows->take($limit) : $rows, $chunkSize);
    }

    /** Mouser's lifecycle wording inside the stored API response, if there is any. */
    private function lifecycleFrom(string $raw): string
    {
        $flat = strtolower(str_replace(['\\', ' '], '', $raw));

        return match (true) {
            str_contains($flat, '"lifecyclestatus":"obsolete') => 'obsolete',
            str_contains($flat, '"lifecyclestatus":"endoflife') => 'eol',
            str_contains($flat, '"lifecyclestatus":"notrecommended') => 'nrnd',
            default => '',
        };
    }

    /** @return \Generator<int, array<string, string|null>> */
    private function csvRows(SplFileObject $file): \Generator
    {
        $headers = null;
        $rowNumber = 0;

        foreach ($file as $row) {
            $rowNumber++;
            if (! is_array($row) || ($row === [null])) {
                continue;
            }

            if ($headers === null) {
                $headers = array_map(
                    fn ($h) => Str::of((string) $h)->lower()->trim()->replaceMatches('/[^a-z0-9]+/', '_')->trim('_')->toString(),
                    $row
                );
                continue;
            }

            $assoc = [];
            foreach ($headers as $i => $key) {
                if ($key !== '') {
                    $value = isset($row[$i]) ? trim((string) $row[$i]) : null;
                    // Database exports write empty values as the word NULL.
                    $assoc[$key] = $value === 'NULL' ? '' : $value;
                }
            }

            yield $rowNumber => $assoc;
        }
    }

    /**
     * @param  iterable<int, array<string, string|null>>  $rows
     * @return array{imported: int, skipped: int, errors: array<int, string>}
     */
    private function importRows(string $type, iterable $rows, int $chunkSize): array
    {
        $batch = [];
        $imported = 0;
        $skipped = 0;
        $errors = [];

        foreach ($rows as $rowNumber => $assoc) {
            try {
                $record = match ($type) {
                    'parts' => $this->mapPartRow($assoc),
                    'surplus' => $this->mapSurplusRow($assoc),
                    'replacements' => $this->mapReplacementRow($assoc),
                    default => throw new RuntimeException("Unsupported import type: {$type}"),
                };
            } catch (RuntimeException $e) {
                $skipped++;
                if (count($errors) < 100) {
                    $errors[] = "Row {$rowNumber}: {$e->getMessage()}";
                }
                continue;
            }

            $batch[] = $record;

            if (count($batch) >= $chunkSize) {
                $imported += $this->flushBatch($type, $batch);
                $batch = [];
            }
        }

        if ($batch !== []) {
            $imported += $this->flushBatch($type, $batch);
        }

        return [
            'imported' => $imported,
            'skipped' => $skipped,
            'errors' => $errors,
        ];
    }

    private function mapPartRow(array $row): array
    {
        // product_key is the part number column in the Simplytronix export.
        $mpn = strtoupper((string) ($row['part_number'] ?? $row['mpn'] ?? $row['product_key'] ?? ''));
        $mfr = trim((string) ($row['manufacturer'] ?? $row['mfr'] ?? ''));

        if ($mpn === '' || $mfr === '') {
            throw new RuntimeException('part_number and manufacturer are required.');
        }
        if (mb_strlen($mpn) > 255 || mb_strlen($mfr) > 255) {
            throw new RuntimeException('part_number or manufacturer is too long.');
        }

        $existing = Part::where('manufacturer', $mfr)->where('part_number', $mpn)->first();

        $lifecycle = strtolower((string) ($row['lifecycle_status'] ?? ''));
        if (! in_array($lifecycle, ['active', 'nrnd', 'eol', 'obsolete', 'hard_to_find'], true)) {
            $lifecycle = $existing->lifecycle_status ?? 'active';
        }

        $now = now();

        $rohsRaw = strtolower((string) ($row['rohs_compliant'] ?? ''));
        $rohs = match (true) {
            in_array($rohsRaw, ['1', 'true', 'yes', 'compliant'], true) => true,
            in_array($rohsRaw, ['0', 'false', 'no', 'non-rohs'], true) => false,
            default => $existing->rohs_compliant ?? true,
        };

        $leadWeeks = is_numeric($row['lead_time_weeks'] ?? null)
            ? (int) $row['lead_time_weeks']
            : $existing->lead_time_weeks;

        $typicalPrice = is_numeric($row['typical_price'] ?? null)
            ? (float) $row['typical_price']
            : $existing->typical_price;

        $eolDate = ($row['eol_date'] ?? '') !== '' ? $row['eol_date'] : $existing?->eol_date?->toDateString();

        // Blank CSV/dump cells keep what is already stored.
        return [
            'part_number' => $mpn,
            'manufacturer' => $mfr,
            'category' => Str::limit(($row['category'] ?? '') ?: ($existing->category ?? 'Uncategorized'), 250),
            'description' => Str::limit(($row['description'] ?? '') ?: ($existing->description ?? ''), 250),
            'package_type' => ($row['package_type'] ?? '') !== '' ? Str::limit($row['package_type'], 120) : $existing->package_type,
            'lifecycle_status' => $lifecycle,
            'eol_date' => $eolDate,
            'rohs_compliant' => $rohs,
            'lead_time_weeks' => $leadWeeks,
            'typical_price' => $typicalPrice,
            'datasheet_url' => ($row['datasheet_url'] ?? '') !== '' ? Str::limit($row['datasheet_url'], 500) : $existing->datasheet_url,
            'sourcing_note' => ($row['sourcing_note'] ?? '') !== '' ? $row['sourcing_note'] : $existing->sourcing_note,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    private function mapSurplusRow(array $row): array
    {
        $mpn = strtoupper((string) ($row['part_number'] ?? $row['mpn'] ?? ''));
        $partId = Part::where('part_number', $mpn)->value('id');

        if (! $partId) {
            throw new RuntimeException("Unknown part_number '{$mpn}'. Import parts first.");
        }

        $qty = (int) ($row['quantity'] ?? 0);
        if ($qty < 1) {
            throw new RuntimeException('quantity must be >= 1.');
        }

        $lotCode = (string) ($row['lot_code'] ?? '');
        $supplierCode = (string) ($row['supplier_code'] ?? '');
        $sourceType = strtolower((string) ($row['source_type'] ?? ''));

        if ($lotCode === '' || $supplierCode === '') {
            throw new RuntimeException('lot_code and supplier_code are required.');
        }
        if (! in_array($sourceType, StockOffer::SOURCE_TYPES, true)) {
            throw new RuntimeException('source_type must be one of: '.implode(', ', StockOffer::SOURCE_TYPES).'.');
        }

        $now = now();

        return [
            'part_id' => $partId,
            'lot_code' => $lotCode,
            'supplier_code' => $supplierCode,
            'source_type' => $sourceType,
            'is_verified' => false,
            'verification_level' => 'unverified',
            'quantity' => $qty,
            'unit_price' => is_numeric($row['unit_price'] ?? null) ? (float) $row['unit_price'] : 0,
            'date_code' => ($row['date_code'] ?? '') !== '' ? $row['date_code'] : null,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    private function mapReplacementRow(array $row): array
    {
        $origMpn = strtoupper((string) ($row['original_mpn'] ?? $row['original_part_number'] ?? ''));
        $replMpn = strtoupper((string) ($row['replacement_mpn'] ?? $row['replacement_part_number'] ?? ''));

        $origId = Part::where('part_number', $origMpn)->value('id');
        $replId = Part::where('part_number', $replMpn)->value('id');

        if (! $origId || ! $replId || $origId === $replId) {
            throw new RuntimeException("Invalid or missing part pair ({$origMpn} -> {$replMpn}).");
        }

        $now = now();

        return [
            'original_part_id' => $origId,
            'replacement_part_id' => $replId,
            'compatibility' => ($row['compatibility'] ?? '') !== '' ? $row['compatibility'] : 'form_fit_function',
            'confidence' => ($row['confidence'] ?? '') !== '' ? $row['confidence'] : 'candidate',
            'summary' => (string) ($row['summary'] ?? ''),
            'technical_notes' => ($row['technical_notes'] ?? '') !== '' ? $row['technical_notes'] : null,
            'verified_by' => ($row['verified_by'] ?? '') !== '' ? $row['verified_by'] : null,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    private function flushBatch(string $type, array $batch): int
    {
        return DB::transaction(function () use ($type, $batch) {
            if ($type === 'parts') {
                Part::upsert(
                    $batch,
                    ['manufacturer', 'part_number'],
                    [
                        'category',
                        'description',
                        'package_type',
                        'lifecycle_status',
                        'eol_date',
                        'rohs_compliant',
                        'lead_time_weeks',
                        'typical_price',
                        'datasheet_url',
                        'sourcing_note',
                        'updated_at',
                    ]
                );
                return count($batch);
            }

            if ($type === 'surplus') {
                // Re-uploading a lot updates it without changing its review state.
                StockOffer::upsert(
                    $batch,
                    ['lot_code'],
                    ['part_id', 'supplier_code', 'source_type', 'quantity', 'unit_price', 'date_code', 'updated_at']
                );
                return count($batch);
            }

            Replacement::upsert(
                $batch,
                ['original_part_id', 'replacement_part_id'],
                ['compatibility', 'confidence', 'summary', 'technical_notes', 'verified_by', 'updated_at']
            );

            return count($batch);
        });
    }
}