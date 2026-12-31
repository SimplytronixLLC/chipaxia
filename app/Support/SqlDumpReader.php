<?php

namespace App\Support;

use Generator;
use RuntimeException;

/**
 * Reads the rows of one table from a MySQL / phpMyAdmin dump without needing
 * a MySQL server. The file is only parsed as text: nothing in it is executed.
 */
class SqlDumpReader
{
    private const STRING = "'(?:[^'\\\\]++|\\\\.|'')*+'";

    /** @return Generator<int, array<string, string|null>> */
    public static function rows(string $path, string $table): Generator
    {
        $handle = fopen($path, 'r');
        if ($handle === false) {
            throw new RuntimeException('Could not open SQL dump.');
        }
        $insert = '/^INSERT INTO `'.preg_quote($table, '/').'` \(([^)]*)\) VALUES/';
        $row = '/\G[\s,]*+\(((?:'.self::STRING."|[^()']++)*+)\)/s";
        $value = '/\G\s*+('.self::STRING."|[^,']*+)\s*+(?:,|$)/s";

        $columns = null;
        $buffer = '';
        $number = 0;

        while (($line = fgets($handle)) !== false) {
            if ($columns === null) {
                if (! preg_match($insert, $line, $match)) {
                    continue;
                }
                $columns = array_map(fn ($c) => trim($c, ' `'), explode(',', $match[1]));
                $line = substr($line, strlen($match[0]));
            }

            $buffer .= $line;
            $offset = 0;

            while (preg_match($row, $buffer, $match, 0, $offset)) {
                $offset += strlen($match[0]);
                preg_match_all($value, $match[1], $values);
                $values = array_slice($values[1], 0, count($columns));

                if (count($values) !== count($columns)) {
                    throw new RuntimeException('Could not read row '.($number + 1).' of the dump.');
                }

                yield ++$number => array_combine($columns, array_map(self::decode(...), $values));
            }

            if (preg_last_error() !== PREG_NO_ERROR) {
                throw new RuntimeException('Could not read the dump: '.preg_last_error_msg());
            }

            $buffer = substr($buffer, $offset);

            // A semicolon ends this INSERT; the next one repeats the column list.
            if (str_starts_with(ltrim($buffer), ';')) {
                $columns = null;
                $buffer = '';
            }
        }

        fclose($handle);
    }

    private static function decode(string $value): ?string
    {
        $value = trim($value);

        if (! str_starts_with($value, "'")) {
            return strtoupper($value) === 'NULL' ? null : $value;
        }

        return strtr(substr($value, 1, -1), [
            '\\\\' => '\\', "\\'" => "'", "''" => "'", '\\"' => '"',
            '\\n' => "\n", '\\r' => "\r", '\\t' => "\t", '\\0' => '', '\\Z' => '',
        ]);
    }
}
