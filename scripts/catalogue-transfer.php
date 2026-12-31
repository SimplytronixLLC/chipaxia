<?php

// CLI only. Run with PHP from the repository root.
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$tables = ['parts', 'part_candidates', 'alternate_candidates'];
$mode = $argv[1] ?? '';
$path = $argv[2] ?? '';
if (! $path || ! in_array($mode, ['export', 'import'], true)) {
    fwrite(STDERR, "Usage: php scripts/catalogue-transfer.php export|import /private/catalogue.jsonl.gz\n");
    exit(1);
}
try {
    if ($mode === 'export') {
        if (DB::getDriverName() !== 'sqlite' || app()->environment('production') || file_exists($path)) {
            throw new RuntimeException('Export requires non-production SQLite and a new output path.');
        }
        $tmp = $path.'.partial';
        if (file_exists($tmp)) {
            throw new RuntimeException('Partial export already exists.');
        }
        $fp = gzopen($tmp, 'wb6');
        if (! $fp) {
            throw new RuntimeException('Cannot open export.');
        }
        $write = static function ($value) use ($fp) {
            $line = json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)."\n";
            if (gzwrite($fp, $line) !== strlen($line)) {
                throw new RuntimeException('Export write failed.');
            }
        };
        DB::transaction(function () use ($tables, $write) {
            $counts = [];
            foreach ($tables as $table) {
                $counts[$table] = DB::table($table)->count();
            }
            $write(['format' => 1, 'counts' => $counts]);
            foreach ($tables as $table) {
                $n = 0;
                DB::table($table)->orderBy('id')->chunkById(250, function ($rows) use ($table, $write, &$n) {
                    foreach ($rows as $row) {
                        $row = (array) $row;
                        if ($table === 'part_candidates') {
                            unset($row['ca_retry_at'], $row['publish_retry_at']);
                        }
                        if ($table === 'alternate_candidates' && ($row['status'] !== 'candidate' || $row['reviewed_by'] !== null || $row['reviewed_at'] !== null)) {
                            throw new RuntimeException('Reviewed candidate requires manual review.');
                        }
                        $write(['table' => $table, 'row' => $row]);
                        $n++;
                    }
                });
                if ($n !== $counts[$table]) {
                    throw new RuntimeException('Export count mismatch.');
                }
                echo "$table: $n exported\n";
            }
            $write(['end' => $counts]);
        });
        if (! gzclose($fp) || ! rename($tmp, $path)) {
            throw new RuntimeException('Cannot finalize export.');
        }
        echo 'SHA256: '.hash_file('sha256', $path).PHP_EOL;
    } else {
        if (DB::getDriverName() !== 'mysql' || ! app()->environment('production') || ! app()->isDownForMaintenance()) {
            throw new RuntimeException('Import requires production MySQL in maintenance mode.');
        }
        $fp = gzopen($path, 'rb');
        if (! $fp) {
            throw new RuntimeException('Cannot open archive.');
        }
        $read = static function () use ($fp) {
            $line = gzgets($fp);
            if ($line === false) {
                throw new RuntimeException('Unexpected archive end.');
            }

            return json_decode($line, true, 512, JSON_THROW_ON_ERROR);
        };
        $header = $read();
        if (($header['format'] ?? null) !== 1 || array_keys($header['counts'] ?? []) !== $tables) {
            throw new RuntimeException('Invalid header.');
        }
        $counts = $header['counts'];
        DB::transaction(function () use ($tables, $counts, $read, $fp) {
            foreach ($tables as $table) {
                if (DB::table($table)->exists()) {
                    throw new RuntimeException("Destination $table is not empty.");
                }
            }
            foreach ($tables as $table) {
                $columns = Schema::getColumnListing($table);
                sort($columns);
                $batch = [];
                $last = 0;
                $count = $counts[$table];
                if (! is_int($count) || $count < 0) {
                    throw new RuntimeException('Invalid count.');
                }
                for ($i = 0; $i < $count; $i++) {
                    $record = $read();
                    if (($record['table'] ?? null) !== $table || ! is_array($record['row'] ?? null)) {
                        throw new RuntimeException('Unexpected record.');
                    }
                    $row = $record['row'];
                    ksort($row);
                    if (array_keys($row) !== $columns || ! is_int($row['id']) || $row['id'] <= $last) {
                        throw new RuntimeException("Invalid schema or ID in $table.");
                    }
                    $last = $row['id'];
                    if ($table === 'alternate_candidates' && ($row['status'] !== 'candidate' || $row['reviewed_by'] !== null || $row['reviewed_at'] !== null)) {
                        throw new RuntimeException('Reviewed candidate not permitted.');
                    }
                    $batch[] = $row;
                    if (count($batch) === 250) {
                        DB::table($table)->insert($batch);
                        $batch = [];
                    }
                }
                if ($batch) {
                    DB::table($table)->insert($batch);
                }
                if (DB::table($table)->count() !== $count) {
                    throw new RuntimeException('Import count mismatch.');
                }
                echo "$table: $count staged\n";
            }
            if ($read() !== ['end' => $counts] || gzgets($fp) !== false) {
                throw new RuntimeException('Invalid archive footer.');
            }
            foreach (['original_part_id', 'candidate_part_id'] as $column) {
                if (DB::table('alternate_candidates as a')->leftJoin('parts as p', 'a.'.$column, '=', 'p.id')->whereNull('p.id')->exists()) {
                    throw new RuntimeException('Orphan alternate candidate.');
                }
            }
        });
        gzclose($fp);
        echo "Import committed successfully.\n";
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Transfer failed: '.$e->getMessage().PHP_EOL);
    exit(1);
}
