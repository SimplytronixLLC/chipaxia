<?php

namespace App\Services\Medhoryn;

use Illuminate\Support\Facades\DB;
use RuntimeException;

final class AttachmentRowExtractor
{
    public function __construct(private SpreadsheetReader $reader, private RequirementHeaderMapper $mapper) {}

    public function extract(int $attachmentId, string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'medhoryn-');
        if ($path === false) {
            throw new RuntimeException('Temporary attachment storage unavailable.');
        }
        try {
            if (file_put_contents($path, $content) !== strlen($content)) {
                throw new RuntimeException('Temporary attachment write failed.');
            }
            $sheet = $this->reader->read($path, 1, 101);
            $rows = $sheet['rows'];
            $header = array_shift($rows) ?? [];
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
                DB::table('medhoryn_attachment_rows')->insertOrIgnore([
                    'attachment_id' => $attachmentId,
                    'row_number' => $index + 2,
                    'part_number' => $part,
                    'manufacturer' => $manufacturer === '' ? null : mb_substr($manufacturer, 0, 120),
                    'quantity' => preg_match('/^[0-9]{1,10}$/D', $quantity) ? (int) $quantity : null,
                    'status' => 'review_required',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            return $sheet['total_rows'] > 101 ? 'partial_review' : 'extracted_review';
        } finally {
            unlink($path);
        }
    }

    /** @param array<int, mixed> $row */
    private function cell(array $row, ?int $index): string
    {
        $value = $index === null ? null : ($row[$index] ?? null);

        return is_scalar($value) ? trim((string) $value) : '';
    }
}
