<?php

namespace App\Services;

use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Suggests specs from the first pages of a datasheet. Fixed patterns only, so
 * nothing is made up; a person still confirms each value before it is used.
 */
class DatasheetReader
{
    private const PATTERNS = [
        'Package' => '/\b((?:VQFN|WQFN|QFN|TQFP|LQFP|TSSOP|SSOP|MSOP|SOIC|DFN|TFBGA|FBGA|BGA)-?\d{1,3}|SOT-?23(?:-\d)?)\b/u',
        'Supply Voltage' => '/(?:supply|input|operating)\h+voltage[^\n]{0,40}?(\d+(?:\.\d+)?\h*V?\h*(?:to|–|~)\h*\d+(?:\.\d+)?\h*V)\b/iu',
        'Operating Temperature' => '/([-–−]\h?\d{2}\h*°?\h*C?\h*(?:to|~)\h*\+?\h?\d{2,3}\h*°\h*C)/u',
        'Clock Frequency' => '/(\d+(?:\.\d+)?\h*MHz)\b/u',
        'Flash Memory' => '/(\d+\h*[KM]i?B)\h+(?:of\h+)?(?:\w+\h+){0,2}flash/iu',
        'RAM' => '/(\d+\h*[KM]i?B)\h+(?:of\h+)?S?RAM\b/iu',
        'Output Current' => '/output\h+current[^\n]{0,30}?(\d+(?:\.\d+)?\h*m?A)\b/iu',
    ];

    public function text(string $pdfPath): string
    {
        $result = Process::timeout(30)->run([config('harvest.pdftotext'), '-layout', '-enc', 'UTF-8', '-l', '3', $pdfPath, '-']);

        if ($result->failed()) {
            throw new RuntimeException('Could not read the PDF. Check that pdftotext is installed and PDFTOTEXT_PATH is right.');
        }

        return $result->output();
    }

    /** @return array<int, array{name: string, value: string, line: string}> */
    public function suggest(string $text): array
    {
        $suggestions = [];

        foreach (self::PATTERNS as $name => $pattern) {
            $found = [];

            foreach (preg_split('/\R/u', $text) ?: [] as $line) {
                preg_match_all($pattern, $line, $matches);

                foreach ($matches[1] as $value) {
                    $found[Str::lower(preg_replace('/\s+/u', '', $value))] = [
                        'name' => $name,
                        'value' => Str::squish($value),
                        'line' => Str::limit(Str::squish($line), 200),
                    ];
                }
            }

            // Two different values often means a family datasheet, so suggest neither.
            if (count($found) === 1) {
                $suggestions[] = reset($found);
            }
        }

        return $suggestions;
    }
}
