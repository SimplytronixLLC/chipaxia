<?php

namespace App\Services\Medhoryn;

use Illuminate\Support\Facades\DB;

final class PdfCatalogueCandidates
{
    /** @return list<array{part_number: string, line: int, candidate_part_id: int}> */
    public function find(string $text): array
    {
        $tokens = [];
        foreach (explode("\n", substr($text, 0, 262144)) as $index => $line) {
            preg_match_all('/(?<![A-Za-z0-9])[A-Za-z0-9][A-Za-z0-9._+\/-]{3,79}(?![A-Za-z0-9])/', $line, $matches);
            foreach ($matches[0] as $token) {
                if (preg_match('/[A-Za-z]/', $token) && preg_match('/[0-9]/', $token)) {
                    $tokens[strtoupper($token)] ??= $index + 1;
                }
                if (count($tokens) >= 500) {
                    break 2;
                }
            }
        }
        $result = [];
        foreach (array_chunk(array_keys($tokens), 100) as $batch) {
            $parts = DB::table('parts')->whereIn('part_number', $batch)->select('id', 'part_number')->limit(1000)->get()->groupBy(fn ($part) => strtoupper((string) $part->part_number));
            foreach ($parts as $key => $matches) {
                if ($matches->count() !== 1 || ! isset($tokens[$key])) {
                    continue;
                }
                $part = $matches->first();
                $result[] = ['part_number' => (string) $part->part_number, 'line' => $tokens[$key], 'candidate_part_id' => (int) $part->id];
            }
        }
        return $result;
    }
}
