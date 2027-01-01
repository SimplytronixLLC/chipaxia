<?php

namespace App\Services\Medhoryn;

use Illuminate\Support\Facades\DB;
use RuntimeException;

final class AttachmentRowExtractor
{
    public function __construct(private SpreadsheetReader $reader, private RequirementHeaderMapper $mapper, private HistoricalCatalogueMatcher $matcher) {}

    public function extract(int $attachmentId, string $content, int $start = 2): string
    {
        if ($start < 2 || $start > 10002) {
            throw new RuntimeException('Invalid attachment row cursor.');
        }
        $path = tempnam(sys_get_temp_dir(), 'medhoryn-');
        if ($path === false) {
            throw new RuntimeException('Temporary attachment storage unavailable.');
        }
        try {
            if (file_put_contents($path, $content) !== strlen($content)) {
                throw new RuntimeException('Temporary attachment write failed.');
            }
            $header = $this->reader->read($path, 1, 1)['rows'][0] ?? [];
            $sheet = $this->reader->read($path, $start, 100);
            $rows = $sheet['rows'];
            $mapping = $this->mapper->map($header);
            if (! isset($mapping['part_number'])) {
                return 'mapping_review';
            }
            foreach ($rows as $index => $row) {
                $part = $this->cell($row, $mapping['part_number']);
                if ($part === '' || strlen($part) > 120 || ! preg_match('/^[A-Za-z0-9][A-Za-z0-9 ._+\\/-]*$/D', $part)) {
                    continue;
                }
                $manufacturer = $this->cell($row, $mapping['manufacturer'] ?? null);
                $quantity = $this->cell($row, $mapping['quantity'] ?? null);
                $currency = strtoupper($this->cell($row, $mapping['currency'] ?? null));
                $usd = $currency === 'USD' || $currency === '';
                $candidate = $this->matcher->match($part, $manufacturer === '' ? null : $manufacturer);
                DB::table('medhoryn_attachment_rows')->insertOrIgnore([
                    'attachment_id' => $attachmentId,
                    'row_number' => $index + $start,
                    'part_number' => $part,
                    'manufacturer' => $manufacturer === '' ? null : mb_substr($manufacturer, 0, 120),
                    'quantity' => preg_match('/^[0-9]{1,10}$/D', $quantity) ? (int) $quantity : null,
                    'target_price_usd' => $usd ? $this->price($this->cell($row, $mapping['target_price_usd'] ?? null)) : null,
                    'quoted_price_usd' => $usd ? $this->price($this->cell($row, $mapping['quoted_price_usd'] ?? null)) : null,
                    'requirement_date' => $this->date($this->cell($row, $mapping['requirement_date'] ?? null)),
                    'source_reference' => mb_substr($this->cell($row, $mapping['source_reference'] ?? null), 0, 191) ?: null,
                    'candidate_part_id' => $candidate['part_id'],
                    'catalogue_match_status' => $candidate['status'],
                    'status' => 'review_required',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            return $sheet['total_rows'] >= $start + 100 ? 'partial_review' : 'extracted_review';
        } finally {
            unlink($path);
        }
    }

    private function date(string $value): ?string
    {
        if (! preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $value, $parts)) {
            return null;
        }

        return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) ? $value : null;
    }

    private function price(string $value): ?string
    {
        return preg_match('/^[0-9]{1,12}(?:\\.[0-9]{1,6})?$/D', $value) ? $value : null;
    }

    /** @param array<int, mixed> $row */
    private function cell(array $row, ?int $index): string
    {
        $value = $index === null ? null : ($row[$index] ?? null);

        return is_scalar($value) ? trim((string) $value) : '';
    }
}
