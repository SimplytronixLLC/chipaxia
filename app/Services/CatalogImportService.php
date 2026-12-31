<?php

namespace App\Services;

use App\Models\Part;
use App\Models\PartCandidate;
use App\Models\Replacement;
use App\Models\StockOffer;
use App\Support\SqlDumpReader;
use Closure;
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
    public function importSqlDump(string $fullPath, ?int $limit = null, int $chunkSize = 500, ?Closure $progress = null): array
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

        return $this->importRows('parts', $limit ? $rows->take($limit) : $rows, $chunkSize, $progress);
    }

    /**
     * Technical specs on a candidate. How it is packed for shipping does not count.
     *
     * @return array<string, string>
     */
    public function candidateSpecs(PartCandidate $candidate): array
    {
        $raw = json_decode($candidate->raw_data, true) ?: [];
        $digikey = config('harvest.digikey.show_on_site') ? ($raw['DigiKey']['specs'] ?? []) : [];

        return array_filter(
            $this->extractSpecifications($raw) + $digikey,
            fn (string $name) => ! preg_match('/packaging|pack (qty|quantity)|digi-?key/i', $name),
            ARRAY_FILTER_USE_KEY,
        );
    }

    /**
     * Specs of the same chip in other packaging, already in the catalog. Only the
     * maker's own reel and tube endings are swapped, and an admin still confirms.
     *
     * @return array<int, array{name: string, value: string, line: string}>
     */
    public function siblingSpecs(PartCandidate $candidate): array
    {
        $mpn = $candidate->part_number;
        $maker = PartHarvester::makerKey($candidate->manufacturer);

        $variants = match (true) {
            // ATSAMD20G18A-MUT and -MU; PIC16F877AT-I/PT and PIC16F877A-I/PT.
            str_starts_with($maker, 'microchip') => [preg_replace('/T$/', '', $mpn), preg_replace('/T(?=-)/', '', $mpn), $mpn.'T'],
            // DBVR and DBVT are two reel sizes.
            $maker === 'texasinstruments' => [preg_replace('/R$/', 'T', $mpn), preg_replace('/T$/', 'R', $mpn), preg_replace('/R$/', '', $mpn)],
            $maker === 'infineon' => [preg_replace('/TRPBF$/', 'PBF', $mpn), preg_replace('/PBF$/', 'TRPBF', $mpn)],
            $maker === 'micron' => [preg_replace('/ TR$/', '', $mpn), $mpn.' TR'],
            default => [],
        };

        $sibling = Part::whereIn('part_number', array_diff(array_unique($variants), [$mpn]))
            ->whereNotNull('specifications')
            ->get()
            ->first(fn (Part $part) => PartHarvester::makerKey($part->manufacturer) === $maker);

        if (! $sibling) {
            return [];
        }

        return collect(is_array($sibling->specifications) ? $sibling->specifications : [])
            ->reject(fn ($value, $name) => preg_match('/packaging|pack (qty|quantity)|lead time|availability|stock/i', (string) $name) === 1)
            ->map(fn ($value, $name) => [
                'name' => (string) $name,
                'value' => (string) $value,
                'line' => "Same as {$sibling->part_number} in your catalog",
            ])
            ->values()
            ->all();
    }

    /** Adds a reviewed candidate to the catalog. */
    public function publishCandidate(PartCandidate $candidate): void
    {
        $specs = $this->candidateSpecs($candidate);

        if ($specs === []) {
            throw new RuntimeException("{$candidate->part_number} has no specs.");
        }

        $raw = json_decode($candidate->raw_data, true) ?: [];
        $rohs = strtolower((string) ($raw['ROHSStatus'] ?? ''));
        $fromDigiKey = config('harvest.digikey.show_on_site') && ! empty($raw['DigiKey']['specs']);

        // Keep the import from filling details out of the specs being replaced.
        if ($fromDigiKey) {
            unset($raw['ProductAttributes'], $raw['specifications'], $raw['PackageType'], $raw['package_type'], $raw['Packaging']);
        }

        $summary = $this->importRows('parts', [[
            'part_number' => $candidate->part_number,
            'manufacturer' => $candidate->manufacturer,
            'category' => (string) $candidate->category,
            'description' => (string) $candidate->description,
            'lifecycle_status' => $this->lifecycleFrom($candidate->raw_data),
            'rohs_compliant' => match (true) {
                str_contains($rohs, 'not compliant'), str_contains($rohs, 'non') => 'no',
                str_contains($rohs, 'compliant') => 'yes',
                default => '',
            },
            'raw_data' => $fromDigiKey ? json_encode($raw, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : $candidate->raw_data,
            'package_type' => $fromDigiKey ? (string) ($specs['Package / Case'] ?? '') : '',
            'specifications' => json_encode($specs, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ]], 1);

        if ($summary['imported'] !== 1) {
            throw new RuntimeException($summary['errors'][0] ?? 'The part could not be published.');
        }

        Part::where('manufacturer', $candidate->manufacturer)
            ->where('part_number', $candidate->part_number)
            ->update([
                'data_source' => $candidate->source,
                'specs_source' => $fromDigiKey ? 'DigiKey' : null,
            ]);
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
    private function importRows(string $type, iterable $rows, int $chunkSize, ?Closure $progress = null): array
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
                if ($progress) {
                    $progress($imported);
                }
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

    /**
     * @param  array<string, string|null>  $row
     * @return array<string, mixed>
     */
    private function mapPartRow(array $row): array
    {
        $row = $this->enrichRowFromRawData($row);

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
            : $existing?->lead_time_weeks;

        $typicalPrice = is_numeric($row['typical_price'] ?? null)
            ? (float) $row['typical_price']
            : $existing?->typical_price;

        $rohsStatus = ($row['rohs_status'] ?? '') ?: $existing?->rohs_status;

        // upsert() skips model casts, so this has to be the stored JSON text.
        $specsJson = ($row['specifications'] ?? '') ?: $existing?->getRawOriginal('specifications');

        $eolDate = ($row['eol_date'] ?? '') !== '' ? $row['eol_date'] : $existing?->eol_date?->toDateString();

        // Blank CSV/dump cells keep what is already stored.
        return [
            'part_number' => $mpn,
            'manufacturer' => $mfr,
            'category' => Str::limit(($row['category'] ?? '') ?: ($existing->category ?? 'Uncategorized'), 250),
            'description' => Str::limit(($row['description'] ?? '') ?: ($existing->description ?? ''), 250),
            'package_type' => ($row['package_type'] ?? '') !== '' ? Str::limit($row['package_type'], 120) : $existing?->package_type,
            'lifecycle_status' => $lifecycle,
            'eol_date' => $eolDate,
            'rohs_compliant' => $rohs,
            'rohs_status' => $rohsStatus,
            'lead_time_weeks' => $leadWeeks,
            'typical_price' => $typicalPrice,
            'datasheet_url' => $this->webUrl($row['datasheet_url'] ?? '') ?? $existing?->datasheet_url,
            'image_url' => $this->webUrl($row['image_url'] ?? '') ?? $existing?->image_url,
            'specifications' => $specsJson,
            'sourcing_note' => ($row['sourcing_note'] ?? '') !== '' ? $row['sourcing_note'] : $existing?->sourcing_note,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    /**
     * @param  array<string, string|null>  $row
     * @return array<string, mixed>
     */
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

    /**
     * @param  array<string, string|null>  $row
     * @return array<string, mixed>
     */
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

    /**
     * @param  list<array<string, mixed>>  $batch
     */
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
                        'rohs_status',
                        'lead_time_weeks',
                        'typical_price',
                        'datasheet_url',
                        'image_url',
                        'specifications',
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

    /**
     * @param  array<string, string|null>  $row
     * @return array<string, string|null>
     */
    private function enrichRowFromRawData(array $row): array
    {
        // The export has its own columns for these; raw_data only fills gaps.
        $row['image_url'] = $this->webUrl($row['image_url'] ?? '')
            ?? $this->webUrl($row['image'] ?? '') ?? '';
        $row['datasheet_url'] = $this->webUrl($row['datasheet_url'] ?? '')
            ?? $this->webUrl($row['datasheet'] ?? '') ?? '';

        $columnSpecs = json_decode((string) ($row['specs'] ?? ''), true);
        if (is_array($columnSpecs)) {
            $specs = $this->extractSpecifications(['specifications' => $columnSpecs]);
            if ($specs !== []) {
                $row['specifications'] = json_encode($specs, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '';
            }
        }

        $decoded = json_decode(trim((string) ($row['raw_data'] ?? '')), true);
        // Some rows were JSON-encoded twice.
        if (is_string($decoded)) {
            $decoded = json_decode($decoded, true);
        }
        if (! is_array($decoded)) {
            return $row;
        }

        $payload = isset($decoded['Parts'][0]) && is_array($decoded['Parts'][0])
            ? $decoded['Parts'][0]
            : $decoded;

        $rohs = strtolower($this->firstNonEmptyString($payload, ['ROHSStatus', 'RohsStatus']) ?? '');
        if (str_contains($rohs, 'compliant')) {
            $row['rohs_status'] = preg_match('/\b(not|non)\b/', $rohs) ? 'non_compliant' : 'compliant';
        }

        if ($row['datasheet_url'] === '') {
            $datasheet = $this->firstNonEmptyString($payload, [
                'DataSheetUrl',
                'datasheet_url',
                'DatasheetUrl',
                'datasheet',
            ]);
            if ($datasheet !== null) {
                $row['datasheet_url'] = $datasheet;
            }
        }

        if (($row['package_type'] ?? '') === '') {
            $pkg = $this->firstNonEmptyString($payload, [
                'PackageType',
                'package_type',
                'Packaging',
            ]);

            if ($pkg === null && isset($payload['ProductAttributes']) && is_array($payload['ProductAttributes'])) {
                foreach ($payload['ProductAttributes'] as $attr) {
                    $name = strtolower((string) ($attr['AttributeName'] ?? ''));
                    if (str_contains($name, 'package') || str_contains($name, 'case')) {
                        $pkg = trim((string) ($attr['AttributeValue'] ?? ''));
                        if ($pkg !== '') {
                            break;
                        }
                    }
                }
            }

            if ($pkg !== null && $pkg !== '') {
                $row['package_type'] = $pkg;
            }
        }

        if (($row['lead_time_weeks'] ?? '') === '') {
            $weeks = $this->extractLeadTimeWeeks($payload);
            if ($weeks !== null) {
                $row['lead_time_weeks'] = (string) $weeks;
            }
        }

        if (($row['typical_price'] ?? '') === '') {
            $price = $this->extractUnitPriceFromBreaks($payload);
            if ($price !== null) {
                $row['typical_price'] = (string) $price;
            }
        }

        if ($row['image_url'] === '') {
            $imageUrl = $this->firstNonEmptyString($payload, [
                'ImagePath',
                'image_url',
                'ImageUrl',
                'image',
            ]);
            if ($imageUrl !== null) {
                $row['image_url'] = $imageUrl;
            }
        }

        if (($row['specifications'] ?? '') === '') {
            $specs = $this->extractSpecifications($payload);
            if ($specs !== []) {
                $row['specifications'] = json_encode($specs, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '';
            }
        }

        return $row;
    }

    /** Only complete http(s) links that fit the column; anything else is ignored. */
    private function webUrl(?string $value): ?string
    {
        $value = trim((string) $value);

        return preg_match('#^https?://#i', $value) && strlen($value) <= 500 ? $value : null;
    }

    /**
     * @param  array<array-key, mixed>  $source
     * @param  list<string>  $keys
     */
    private function firstNonEmptyString(array $source, array $keys): ?string
    {
        foreach ($keys as $key) {
            $val = $source[$key] ?? null;
            if (is_string($val)) {
                $trimmed = trim($val);
                if ($trimmed !== '' && strtoupper($trimmed) !== 'NULL') {
                    return $trimmed;
                }
            }
        }

        return null;
    }

    /**
     * @param  array<array-key, mixed>  $payload
     */
    private function extractLeadTimeWeeks(array $payload): ?int
    {
        if (isset($payload['lead_time_weeks']) && is_numeric($payload['lead_time_weeks'])) {
            return max(0, (int) $payload['lead_time_weeks']);
        }

        $rawLead = (string) ($payload['LeadTime'] ?? $payload['lead_time'] ?? '');
        if ($rawLead !== '' && preg_match('/(\d+)\s*(week|wk|day|d)/i', $rawLead, $m)) {
            $num = (int) $m[1];

            return str_starts_with(strtolower($m[2]), 'w')
                ? $num
                : max(1, (int) ceil($num / 7));
        }

        return null;
    }

    /**
     * @param  array<array-key, mixed>  $payload
     */
    private function extractUnitPriceFromBreaks(array $payload): ?float
    {
        $breaks = $payload['PriceBreaks'] ?? $payload['price_breaks'] ?? null;
        if (! is_array($breaks) || $breaks === []) {
            return is_numeric($payload['typical_price'] ?? null) ? (float) $payload['typical_price'] : null;
        }

        $parsed = [];
        foreach ($breaks as $break) {
            if (! is_array($break)) {
                continue;
            }
            $qty = (int) preg_replace('/[^\d]/', '', (string) ($break['Quantity'] ?? $break['qty'] ?? 0));
            $rawPrice = (string) ($break['Price'] ?? $break['price'] ?? $break['unit_price'] ?? '');
            $cleanPrice = (float) preg_replace('/[^\d.]/', '', $rawPrice);

            if ($cleanPrice > 0) {
                $parsed[] = ['qty' => $qty > 0 ? $qty : PHP_INT_MAX, 'price' => $cleanPrice];
            }
        }

        if ($parsed === []) {
            return null;
        }

        foreach ($parsed as $tier) {
            if ($tier['qty'] === 100) {
                return $tier['price'];
            }
        }

        usort($parsed, fn (array $a, array $b) => $a['qty'] <=> $b['qty']);

        return $parsed[0]['price'];
    }

    /**
     * @param  array<array-key, mixed>  $payload
     * @return array<string, string>
     */
    private function extractSpecifications(array $payload): array
    {
        $attributes = $payload['ProductAttributes'] ?? $payload['specifications'] ?? null;
        if (! is_array($attributes)) {
            return [];
        }

        if (! array_is_list($attributes)) {
            $specs = [];
            foreach ($attributes as $key => $val) {
                $k = trim((string) $key);
                $v = is_scalar($val) ? trim((string) $val) : '';
                if ($k !== '' && $v !== '') {
                    $specs[$k] = $v;
                }
            }

            return $specs;
        }

        $specs = [];
        foreach ($attributes as $attr) {
            if (! is_array($attr)) {
                continue;
            }

            $name = trim((string) ($attr['AttributeName'] ?? $attr['name'] ?? ''));
            $value = trim((string) ($attr['AttributeValue'] ?? $attr['value'] ?? ''));

            if ($name === '' || $value === '' || strtoupper($value) === 'NULL') {
                continue;
            }

            if (! array_key_exists($name, $specs)) {
                $specs[$name] = Str::limit($value, 200);
            }
        }

        return $specs;
    }
}
