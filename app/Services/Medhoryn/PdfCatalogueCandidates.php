<?php

namespace App\Services\Medhoryn;

use Illuminate\Support\Facades\DB;

final class PdfCatalogueCandidates
{
    /** @return list<array{part_number: string, line: int, candidate_part_id: int, manufacturer: string|null, quantity: int|null, quoted_price_usd: string|null}> */
    public function find(string $text): array
    {
        $tokens = [];
        $lines = explode("\n", substr($text, 0, 262144));
        $occurrences = 0;
        foreach ($lines as $index => $line) {
            preg_match_all('/(?<![A-Za-z0-9])[A-Za-z0-9][A-Za-z0-9._+\/-]{3,79}(?![A-Za-z0-9])/', $line, $matches);
            foreach (array_unique($matches[0]) as $token) {
                if (preg_match('/[A-Za-z]/', $token) && preg_match('/[0-9]/', $token)) {
                    $tokens[strtoupper($token)][] = $index + 1;
                    if (++$occurrences >= 500) {
                        break 2;
                    }
                }
            }
        }
        $result = [];
        foreach (array_chunk(array_keys($tokens), 100) as $batch) {
            $parts = DB::table('parts')->whereIn('part_number', $batch)->select('id', 'part_number', 'manufacturer')->get()->groupBy(fn ($part) => strtoupper((string) $part->part_number));
            foreach ($parts as $key => $matches) {
                if (! isset($tokens[$key])) {
                    continue;
                }
                foreach ($tokens[$key] as $line) {
                    $manufacturer = null;
                    if (preg_match('/\b(?:manufacturer|mfr)\s*[:=]\s*([^;|\r\n]{1,120}?)(?=\s+(?:qty|quantity|unit price|quoted price)\s*[:=]|[;|]|$)/i', $lines[$line - 1], $label) === 1) {
                        $manufacturer = trim($label[1]);
                    }
                    $eligible = $manufacturer === null ? $matches : $matches->filter(fn ($part) => strcasecmp(trim((string) $part->manufacturer), $manufacturer) === 0);
                    if ($eligible->count() !== 1) {
                        continue;
                    }
                    $part = $eligible->first();
                    $result[] = ['part_number' => (string) $part->part_number, 'line' => $line, 'candidate_part_id' => (int) $part->id, 'manufacturer' => $manufacturer, 'quantity' => null, 'quoted_price_usd' => null];
                }
            }
        }
        $counts = array_count_values(array_column($result, 'line'));
        foreach ($result as &$candidate) {
            if ($counts[$candidate['line']] !== 1) {
                continue;
            }
            $line = $lines[$candidate['line'] - 1];
            if (preg_match_all('/\b(?:qty|quantity)\s*[:=]\s*([0-9]{1,9})(?![0-9.,])/i', $line, $qty) === 1) {
                $candidate['quantity'] = (int) $qty[1][0];
            }
            if (preg_match_all('/\b(?:unit price|quoted price)\s*[:=]\s*USD\s*([0-9]{1,12}(?:\.[0-9]{1,6})?)(?![0-9.,])/i', $line, $price) === 1) {
                $candidate['quoted_price_usd'] = $price[1][0];
            }
        }
        unset($candidate);
        return $result;
    }
}
