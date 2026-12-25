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
    public function discoverFor(Part $original, int $limit = 200): array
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
            ->limit(max(1, min($limit, 1000)))
            ->get();

        foreach ($candidates as $candidate) {
            if (! $this->isIc($candidate)) {
                continue;
            }

            $comparison = $this->compare($original, $candidate, $originalSpecs);
            if ($comparison['score'] < 25) {
                continue;
            }

            $record = AlternateCandidate::firstOrNew([
                'original_part_id' => $original->id,
                'candidate_part_id' => $candidate->id,
            ]);
            $wasNew = ! $record->exists;

            // Preserve human review decisions when discovery is rerun.
            $record->fill([
                'score' => $comparison['score'],
                'compatibility' => $comparison['compatibility'],
                'matched_specs' => $comparison['matched'],
                'different_specs' => $comparison['different'],
                'unknown_specs' => $comparison['unknown'],
                'discovery_method' => 'catalog_similarity',
                'discovered_at' => now(),
            ]);

            if ($wasNew) {
                $record->status = 'candidate';
            }

            $record->save();
            $wasNew ? $created++ : $updated++;
        }

        return ['scanned' => $candidates->count(), 'created' => $created, 'updated' => $updated];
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

            if ($this->normalizeValue($value) === $this->normalizeValue($candidateSpecs[$key])) {
                $matched[$key] = ['original' => $value, 'candidate' => $candidateSpecs[$key]];
            } else {
                $different[$key] = ['original' => $value, 'candidate' => $candidateSpecs[$key]];
            }
        }

        $packageMatches = filled($original->package_type)
            && filled($candidate->package_type)
            && $this->normalizeValue($original->package_type) === $this->normalizeValue($candidate->package_type);

        $compared = count($matched) + count($different);
        if ($compared === 0 && ! $packageMatches) {
            return ['score' => 0, 'compatibility' => 'functional_alternate', 'matched' => [], 'different' => [], 'unknown' => $unknown];
        }

        $specRatio = $compared > 0 ? count($matched) / $compared : 0;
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

    private function normalizeValue(string $value): string
    {
        return Str::of($value)->lower()->replaceMatches('/\s+/', ' ')->trim()->toString();
    }
}
