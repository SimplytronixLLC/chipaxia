<?php

namespace App\Services\Medhoryn;

use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;

final class SpreadsheetReader
{
    /** @return array{rows: list<array<int, mixed>>, total_rows: int} */
    public function read(string $path, int $start = 1, int $count = 50): array
    {
        if ($start < 1 || $count < 1 || $count > 500) {
            throw new InvalidArgumentException('Invalid row window.');
        }
        (new SpreadsheetArchiveGuard)->inspect($path);
        $type = IOFactory::identify($path, ['Csv', 'Xlsx', 'Xls']);
        $reader = IOFactory::createReader($type);
        $reader->setReadDataOnly(true);
        $sheets = $reader->listWorksheetInfo($path);
        $sheet = $sheets[0] ?? null;
        if (! $sheet || $sheet['totalRows'] > 10001 || $sheet['totalColumns'] > 100) {
            throw new InvalidArgumentException('Spreadsheet exceeds supported dimensions.');
        }
        $reader->setLoadSheetsOnly($sheet['worksheetName']);
        $reader->setReadFilter(new class($start, $count) implements IReadFilter
        {
            public function __construct(private int $start, private int $count) {}

            public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
            {
                return $row >= $this->start && $row < $this->start + $this->count;
            }
        });
        $book = $reader->load($path);
        try {
            $rows = [];
            $end = min($sheet['totalRows'], $start + $count - 1);
            for ($row = $start; $row <= $end; $row++) {
                $rows[] = $book->getSheet(0)->rangeToArray('A'.$row.':'.$sheet['lastColumnLetter'].$row, null, false, false)[0];
            }

            return ['rows' => $rows, 'total_rows' => $sheet['totalRows']];
        } finally {
            $book->disconnectWorksheets();
        }
    }
}
