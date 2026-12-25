<?php

namespace App\Services;

use App\Models\AlternateCandidate;
use App\Models\Part;
use Illuminate\Support\Str;

/**
 * Generates ranked IC alternate candidates from the local catalog.
 *
 * This is a discovery aid, not an engineering certification system. Pin mapping,
 * electrical limits and timing are not inferred when the source data is absent.
 */
class AlternateDiscoveryService
{
    private const IC_CATEGORY_PATTERN = '/\b(ics?|integrated circuits?|mcu|microcontrollers?|microprocessors?|memory|logic|amplifiers?|interface|converters?|regulators?|drivers?|transceivers?|fpga|cpld|asic|clock|timing|flash|eeprom|dram|sram|nvram|pmic|comparators?|isolators?|flip-flops|latches|dsp|adcs?|dacs?|supervisory|voltage references|battery management|switching controllers|counter shift registers|signal conditioning|inverters|phase locked loops|emmc|fifo|f-ram|serdes)\b/i';

    /**
     * @return array{scanned:int,created:int,updated:int}
     */
    public function discoverFor(Part $original, int $limit = 2): array
    {
        if (! $this->isIc($original)) {
            return ['scanned' => 0, 'created' => 0, 'updated' => 0];
        }

        $created = 0;
        $updated = 0;
        $originalSpecs = $this->normalizeSpecs($original->specifications ?? []);

        $candidates = Part::query()
            ->where('id', '!=', $original->getKey())
            ->where('category', $original->category)
            ->whereNotNull('specifications')
            ->orderBy('id')
            ->cursor();

        $excluded = AlternateCandidate::where('original_part_id', $original->id)->where('status', '!=', 'candidate')->pluck('candidate_part_id')->merge($original->originalReplacements()->pluck('replacement_part_id'))->all();
        $scanned = 0;
        $ranked = [];
        $keep = max(1, min($limit, 2));
        $rejected = ['critical_conflict' => 0, 'insufficient_match' => 0];

        foreach ($candidates as $candidate) {
            $scanned++;
            if (! $this->isIc($candidate) || in_array($candidate->id, $excluded)) {
                continue;
            }

            $comparison = $this->compare($original, $candidate, $originalSpecs);
            if ($this->hasGateDriverConflict($original, $comparison)) {
                $rejected['critical_conflict']++;
                continue;
            }
            if (!$this->strongMatch($original, $comparison)) {
                $rejected['insufficient_match']++;
                continue;
            }
            $ranked[] = [$candidate->id, $comparison];
            usort($ranked, fn ($a, $b) => ($b[1]['score'] <=> $a[1]['score']) ?: ($a[0] <=> $b[0]));
            $ranked = array_slice($ranked, 0, $keep);
        }

        // Invalidate old automatic scores without deleting records or changing reviews.
        AlternateCandidate::where('original_part_id', $original->id)
            ->where('status', 'candidate')->whereNotIn('candidate_part_id', array_column($ranked, 0))
            ->update(['score' => 0]);

        foreach ($ranked as [$candidateId, $comparison]) {
            $record = AlternateCandidate::firstOrNew([
                'original_part_id' => $original->id,
                'candidate_part_id' => $candidateId,
            ]);
            $wasNew = ! $record->exists;

            if (!$wasNew && $record->status !== 'candidate') { continue; }
            // Preserve human review decisions when discovery is rerun.
            $record->fill([
                'score' => $comparison['score'],
                'compatibility' => $comparison['compatibility'],
                'matched_specs' => $comparison['matched'],
                'different_specs' => $comparison['different'],
                'unknown_specs' => $comparison['unknown'],
                'discovery_method' => 'catalog_similarity_v2',
                'discovered_at' => now(),
            ]);

            if ($wasNew) {
                $record->status = 'candidate';
            }

            $record->save();
            $wasNew ? $created++ : $updated++;
        }

        return ['scanned' => $scanned, 'created' => $created, 'updated' => $updated, 'rejected' => $rejected];
    }

    public function eligible(Part $part): bool
    {
        return $this->isIc($part);
    }

    public function qualifies(Part $original, Part $candidate): bool
    {
        $comparison = $this->compare($original, $candidate, $this->normalizeSpecs($original->specifications ?? []));
        return $this->isIc($original) && $this->isIc($candidate)
            && $original->category === $candidate->category
            && $this->strongMatch($original, $comparison);
    }

    private function isIc(Part $part): bool
    {
        $category = (string) $part->category;
        if (preg_match('/\\b(tools?|accessories|boards?|kits?|modules?|cables?|connectors?|sockets?|relays?|oscillators?|industrial|cards?|drives?|analysers?|programmers?|screwdrivers?|fibre optic|thermal interface|ac\\/dc|dc\\/dc)\\b/i', $category)) {
            return false;
        }

        return preg_match(self::IC_CATEGORY_PATTERN, $category) === 1;
    }

    /**
     * @param array<string,mixed> $specs
     * @return array<string,string>
     */
    private function normalizeSpecs(array $specs): array
    {
        $normalized = [];
        foreach ($specs as $name => $value) {
            if (! is_scalar($value) || trim((string) $value) === '') {
                continue;
            }
            $key = Str::of((string) $name)->lower()->replaceMatches('/[^a-z0-9]+/', ' ')->squish()->toString();
            if (in_array($key, ['programmable', 'packaging', 'product status', 'manufacturer', 'series', 'base product number'], true) || preg_match('/digi.?key|mouser/', $key) || in_array(strtolower(trim((string) $value)), ['not verified', 'unknown', 'n/a', '-'], true)) {
                continue;
            }
            $normalized[$key] = trim((string) $value);
        }

        return $normalized;
    }

    /**
     * @param array<string,string> $originalSpecs
     * @return array{score:float,compatibility:string,matched:array<string,array{original:string,candidate:string}>,different:array<string,array{original:string,candidate:string}>,unknown:array<int,string>}
     */
    private function compare(Part $original, Part $candidate, array $originalSpecs): array
    {
        $candidateSpecs = $this->normalizeSpecs($candidate->specifications ?? []);
        $matched = [];
        $different = [];
        $unknown = [];

        foreach ($originalSpecs as $key => $value) {
            if (! array_key_exists($key, $candidateSpecs)) {
                $unknown[] = $key;
                continue;
            }

            if ($this->specMatches($key, $value, $candidateSpecs[$key])) {
                $matched[$key] = ['original' => $value, 'candidate' => $candidateSpecs[$key]];
            } else {
                $different[$key] = ['original' => $value, 'candidate' => $candidateSpecs[$key]];
            }
        }

        $originalPackage = $originalSpecs['package case'] ?? $original->package_type;
        $candidatePackage = $candidateSpecs['package case'] ?? $candidate->package_type;
        $packageMatches = filled($originalPackage) && filled($candidatePackage)
            && $this->normalizeValue($originalPackage) === $this->normalizeValue($candidatePackage);

        $compared = count($matched) + count($different);
        if ($compared === 0 && ! $packageMatches) {
            return ['score' => 0, 'compatibility' => 'functional_alternate', 'matched' => [], 'different' => [], 'unknown' => $unknown];
        }

        $specRatio = count($originalSpecs) > 0 ? count($matched) / count($originalSpecs) : 0;
        $score = 30 + ($packageMatches ? 25 : 0) + ($specRatio * 45);
        $score = round(min(100, $score), 2);

        // Pinout data is not currently stored, so this engine must never claim drop-in.
        return [
            'score' => $score,
            'compatibility' => $packageMatches ? 'engineering_review' : 'functional_alternate',
            'matched' => $matched,
            'different' => $different,
            'unknown' => $unknown,
        ];
    }

    private function strongMatch(Part $original, array $comparison): bool
    {
        if ($comparison['compatibility'] !== 'engineering_review' || $comparison['score'] < 85
            || count($comparison['matched']) < 3 || $comparison['different'] || $comparison['unknown']) {
            return false;
        }
        $required = match (true) {
            (bool) preg_match('/microcontrollers?|mcu/i', $original->category) => ['core processor', 'program memory size', 'ram size', 'speed', 'number of i o', 'voltage supply vcc vdd', 'connectivity', 'package case'],
            (bool) preg_match('/gate drivers?/i', $original->category) => ['driven configuration', 'number of drivers', 'gate type', 'voltage supply', 'current peak output source sink', 'input type', 'package case'],
            (bool) preg_match('/ldo|linear voltage regulator/i', $original->category) => ['output configuration', 'output type', 'voltage input max', 'voltage output min fixed', 'current output', 'voltage dropout max', 'package case'],
            default => [],
        };
        // Other families need their own evidence rules before automatic suggestions.
        return $required !== [] && !array_diff($required, array_keys($comparison['matched']));
    }

    private function hasGateDriverConflict(Part $original, array $comparison): bool
    {
        if (! preg_match('/gate drivers?/i', $original->category)) {
            return false;
        }

        foreach (['driven configuration', 'channel type', 'number of drivers', 'gate type', 'voltage supply', 'high side voltage max bootstrap', 'isolation voltage', 'logic voltage vil vih'] as $key) {
            if (isset($comparison['different'][$key])) {
                return true;
            }
        }

        return false;
    }

    private function specMatches(string $key, string $original, string $candidate): bool
    {
        if ($this->normalizeValue($original) === $this->normalizeValue($candidate)) {
            return true;
        }
        if (in_array($key, ['program memory size', 'ram size', 'eeprom size'], true)) {
            $parse = function (string $v): ?float {
                if (!preg_match('/^(\d+(?:\.\d+)?)\s*([KMG])(?:B|\s*x\s*8)(?:\s*\(\d+[KMG]\s*x\s*8\))?$/i', trim($v), $m)) return null;
                return (float) $m[1] * match (strtoupper($m[2])) { 'K' => 1024, 'M' => 1048576, 'G' => 1073741824 };
            };
            $a = $parse($original); $b = $parse($candidate);
            return $a !== null && $b !== null && $b >= $a;
        }
        if ($key === 'operating temperature') {
            $parse = function (string $v): ?array {
                if (!preg_match('/^(-?\d+(?:\.\d+)?)\s*°C\s*(?:~|–|to)\s*(-?\d+(?:\.\d+)?)\s*°C\s*(?:\((TA|TJ|TC)\))?$/iu', trim($v), $m)) return null;
                return [(float)$m[1], (float)$m[2], strtoupper($m[3] ?? '')];
            };
            $a = $parse($original); $b = $parse($candidate);
            return $a !== null && $b !== null && $a[2] === $b[2] && $b[0] <= $a[0] && $b[1] >= $a[1];
        }
        if ($key === 'number of drivers') {
            return str_replace('single', '1', $this->normalizeValue($original))
                === str_replace('single', '1', $this->normalizeValue($candidate));
        }
        if (in_array($key, ['voltage supply', 'voltage supply vcc vdd', 'high side voltage max bootstrap', 'isolation voltage'], true)) {
            $a = $this->voltageValues($original);
            $b = $this->voltageValues($candidate);
            if ($a === null || $b === null || count($a) !== count($b)) {
                return false;
            }
            // Only operating supply ranges may be compared by containment.
            if (in_array($key, ['voltage supply', 'voltage supply vcc vdd'], true) && count($a) === 2) {
                return $b[0] <= $a[0] && $b[1] >= $a[1];
            }
            return $a === $b;
        }
        return false;
    }

    private function voltageValues(string $value): ?array
    {
        $pattern = '/^\s*(\d+(?:\.\d+)?)\s*(mV|kV|V)?(?:\s*(?:~|–|—|to|-)\s*(\d+(?:\.\d+)?)\s*(mV|kV|V))?\s*$/i';
        if (! preg_match($pattern, $value, $m)) {
            return null;
        }
        $unit = ($m[2] ?? '') ?: ($m[4] ?? '');
        if ($unit === '') {
            return null;
        }
        $convert = fn ($n, $u) => round((float) $n * match (strtolower($u)) {
            'mv' => 0.001, 'kv' => 1000, default => 1,
        }, 9);
        $values = [$convert($m[1], $unit)];
        if (isset($m[3]) && $m[3] !== '') {
            $values[] = $convert($m[3], $m[4]);
            if ($values[0] > $values[1]) {
                return null;
            }
        }
        return $values;
    }

    private function normalizeValue(string $value): string
    {
        return Str::of($value)->lower()->replaceMatches('/\s+/', ' ')->trim()->toString();
    }
}
