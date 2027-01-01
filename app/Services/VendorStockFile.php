<?php

namespace App\Services;

use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use RuntimeException;

final class VendorStockFile
{
    private const ALIASES = [
        'part_number' => ['mpn', 'part number', 'part no', 'part #', 'p/n', 'pn', 'item number', 'manufacturer part number', 'partnumber'],
        'manufacturer' => ['manufacturer', 'mfr', 'mfg', 'brand', 'maker', 'make'],
        'quantity' => ['quantity', 'qty', 'stock', 'available', 'available qty', 'stock qty', 'quantity available'],
        'unit_price' => ['unit price', 'unit price usd', 'price usd', 'usd price', 'cost', 'usd', 'price', 'unit cost'],
        'date_code' => ['date code', 'dc', 'd/c', 'datecode'],
        'currency' => ['currency', 'currency code'],
    ];

    public static function header(string $value): string
    {
        $value = strtolower(trim(str_replace("\xEF\xBB\xBF", '', $value)));
        $value = trim(preg_replace('/[^a-z0-9\/#]+/', ' ', $value));
        foreach (self::ALIASES as $field => $aliases) {
            if (in_array($value, $aliases, true)) {
                return $field;
            }
        }

        return '';
    }

    /** @return array<mixed> */
    public function read(string $path, string $extension): array
    {
        if ($extension === 'xlsx') {
            if (! class_exists(Xlsx::class)) {
                throw new RuntimeException('Excel reader is not installed.');
            }
            $reader = new Xlsx;
            $reader->setReadDataOnly(true);
            $info = $reader->listWorksheetInfo($path);
            if (count($info) > 20) {
                throw new RuntimeException('Too many worksheets.');
            }
            $sheets = [];
            foreach ($info as $sheet) {
                if ($sheet['totalRows'] > 550 || $sheet['totalColumns'] > 100) {
                    throw new RuntimeException('Worksheet exceeds import limits.');
                }
                $reader->setLoadSheetsOnly($sheet['worksheetName']);
                $book = $reader->load($path);
                $sheets[] = $book->getSheet(0)->toArray(null, false, false, false);
                $book->disconnectWorksheets();
            }
        } else {
            $handle = fopen($path, 'r');
            if (! $handle) {
                throw new RuntimeException('Cannot read file.');
            }
            $rows = [];
            try {
                $sample = fgets($handle) ?: '';
                rewind($handle);
                $delimiter = ',';
                foreach (["\t", ';'] as $candidate) {
                    if (count(str_getcsv($sample, $candidate, '"', '')) > count(str_getcsv($sample, $delimiter, '"', ''))) {
                        $delimiter = $candidate;
                    }
                }
                while (($row = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
                    $rows[] = $row;
                    if (count($rows) > 550 || count($row) > 100) {
                        throw new RuntimeException('File exceeds import limits.');
                    }
                }
            } finally {
                fclose($handle);
            }
            $sheets = [$rows];
        }
        $matches = [];
        foreach ($sheets as $sheet) {
            foreach (array_slice($sheet, 0, 25, true) as $i => $row) {
                $map = [];
                $duplicate = false;
                foreach ($row as $col => $value) {
                    $field = self::header((string) $value);
                    if ($field === '') {
                        continue;
                    }
                    if (isset($map[$field])) {
                        $duplicate = true;
                    }
                    $map[$field] = $col;
                }
                if (isset($map['part_number'], $map['manufacturer'], $map['quantity'])) {
                    if ($duplicate) {
                        throw new RuntimeException('Duplicate mapped headers.');
                    }
                    $matches[] = [$sheet, $i, $map];
                    break;
                }
            }
        }
        if (count($matches) !== 1) {
            throw new RuntimeException('Expected exactly one worksheet with recognizable part number, manufacturer and quantity headers.');
        }
        [$sheet, $header, $map] = $matches[0];
        $result = [];
        foreach (array_slice($sheet, $header + 1, null, true) as $i => $cells) {
            if (! array_filter($cells, fn ($v) => trim((string) $v) !== '')) {
                continue;
            }
            $row = [];
            foreach ($map as $field => $col) {
                $row[$field] = trim((string) ($cells[$col] ?? ''));
            }
            $result[] = [$i + 1, $row];
        }

        return $result;
    }
}
