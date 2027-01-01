<?php

namespace App\Services\Medhoryn;

use RuntimeException;
use ZipArchive;

final class SpreadsheetArchiveGuard
{
    public function inspect(string $path): void
    {
        $prefix = file_get_contents($path, false, null, 0, 4);
        if (! is_string($prefix)) {
            throw new RuntimeException('Spreadsheet unavailable.');
        }
        if (! str_starts_with($prefix, 'PK')) {
            return;
        }
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('Invalid spreadsheet archive.');
        }
        try {
            if ($zip->numFiles > 1000) {
                throw new RuntimeException('Spreadsheet archive entry limit exceeded.');
            }
            $total = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = $zip->statIndex($i);
                if ($entry === false) {
                    throw new RuntimeException('Spreadsheet archive metadata unavailable.');
                }
                $size = (int) $entry['size'];
                $total += $size;
                if ($size > 16777216 || $total > 33554432 || $size > 200 * max(1, (int) $entry['comp_size'])) {
                    throw new RuntimeException('Spreadsheet archive expansion limit exceeded.');
                }
            }
        } finally {
            $zip->close();
        }
    }
}
