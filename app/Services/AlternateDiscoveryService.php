<?php

namespace App\Services;

use App\Models\AlternateCandidate;
use App\Models\Part;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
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
     * @return array{scanned:int,created:int,updated:int,rejected?:array<string,int>}
     */
    public function discoverFor(Part $original, int $limit = 2): array
    {
        if (! $this->isIc($original)) {
            return ['scanned' => 0, 'created' => 0, 'updated' => 0];
        }

        $created = 0;
        $updated = 0;
        $originalSpecs = $this->normalizeSpecs($original->specifications ?? []);

        $required = $this->requiredSpecs($original);
        if (! $required || array_diff($required, array_keys($originalSpecs))) {
            AlternateCandidate::where('original_part_id', $original->id)->where('status', 'candidate')->update(['score' => 0]);

            return ['scanned' => 0, 'created' => 0, 'updated' => 0, 'rejected' => ['unsupported_or_missing_evidence' => 1]];
        }

        $packageKey = $this->packageKey($original->specifications ?? []);
        $candidates = Part::query()
            ->where('id', '!=', $original->getKey())
            ->where('category', $original->category)
            ->whereNotNull('specifications')
            ->when(config('ic_discovery.use_package_index', false), fn ($q) => $q->where(fn ($p) => $p->where('discovery_package_key', $packageKey)->orWhereNull('discovery_package_key')))
            ->orderBy('id')
            ->cursor();

        $excluded = AlternateCandidate::where('original_part_id', $original->id)->where('status', '!=', 'candidate')->pluck('candidate_part_id')->merge($original->originalReplacements()->pluck('replacement_part_id'))->all();
        $scanned = 0;
        $ranked = [];
        $keep = max(1, min($limit, 2));
        $rejected = ['critical_conflict' => 0, 'insufficient_match' => 0, 'package_prefilter' => 0, 'ordering_variant' => 0];

        foreach ($candidates as $candidate) {
            $scanned++;
            if (! $this->isIc($candidate) || in_array($candidate->id, $excluded)) {
                continue;
            }

            $candidateSpecs = $this->normalizeSpecs($candidate->specifications ?? []);
            if (! isset($candidateSpecs['package case']) || $this->normalizeValue($originalSpecs['package case']) !== $this->normalizeValue($candidateSpecs['package case'])) {
                $rejected['package_prefilter']++;

                continue;
            }
            if ($this->orderingKey($original) === $this->orderingKey($candidate)) {
                $rejected['ordering_variant']++;

                continue;
            }
            if (! $this->firmwareCompatible($original, $candidate, $originalSpecs, $candidateSpecs)) {
                $rejected['firmware_evidence'] = ($rejected['firmware_evidence'] ?? 0) + 1;

                continue;
            }
            $comparison = $this->compare($original, $candidate, $originalSpecs);
            if ($this->hasGateDriverConflict($original, $comparison)) {
                $rejected['critical_conflict']++;

                continue;
            }
            if (! $this->strongMatch($original, $comparison)) {
                $rejected['insufficient_match']++;

                continue;
            }
            $key = $this->orderingKey($candidate);
            if (in_array($key, array_column($ranked, 2), true)) {
                continue;
            }
            $ranked[] = [$candidate->id, $comparison, $key];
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

            if (! $wasNew && $record->status !== 'candidate') {
                continue;
            }
            // Preserve human review decisions when discovery is rerun.
            $record->fill([
                'score' => $comparison['score'],
                'compatibility' => $comparison['compatibility'],
                'matched_specs' => $comparison['matched'],
                'different_specs' => $comparison['different'],
                'unknown_specs' => $comparison['unknown'],
                'discovery_method' => 'catalog_similarity_v4',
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

    /**
     * @return list<string>
     */
    public function missingDiscoverySpecs(Part $part): array
    {
        if (! $this->isIc($part)) {
            return [];
        }

        return array_values(array_diff($this->requiredSpecs($part), array_keys($this->normalizeSpecs($part->specifications ?? []))));
    }

    /**
     * @param  array<string, mixed>  $evidence
     * @return array<string, string>
     */
    public function enrichmentFields(Part $part, array $evidence): array
    {
        return array_intersect_key($this->normalizeSpecs($evidence), array_flip($this->missingDiscoverySpecs($part)));
    }

    public function hasDiscoveryEvidence(Part $part): bool
    {
        $required = $this->requiredSpecs($part);

        return $this->isIc($part) && $required !== []
            && ! array_diff($required, array_keys($this->normalizeSpecs($part->specifications ?? [])));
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
            && $this->orderingKey($original) !== $this->orderingKey($candidate)
            && $this->firmwareCompatible($original, $candidate, $this->normalizeSpecs($original->specifications ?? []), $this->normalizeSpecs($candidate->specifications ?? []))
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
     * @param  array<string,mixed>  $specs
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
     * @param  array<string,string>  $originalSpecs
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

    /**
     * @param  array{score: float, compatibility: string, matched: array<string, mixed>, different: array<string, mixed>, unknown: array<int, string>}  $comparison
     */
    private function strongMatch(Part $original, array $comparison): bool
    {
        if ($comparison['compatibility'] !== 'engineering_review' || $comparison['score'] < 85
            || count($comparison['matched']) < 3 || $comparison['different'] || $comparison['unknown']) {
            return false;
        }
        $required = $this->requiredSpecs($original);

        return $required !== [] && ! array_diff($required, array_keys($comparison['matched']));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function orderingVariants(Part $original, int $quantity = 100): array
    {
        if (! $this->isIc($original)) {
            return [];
        }
        $key = $this->orderingKey($original);
        $numbers = $this->orderingNumbers($original);

        return Part::whereIn('part_number', $numbers)->where('category', $original->category)
            ->where('id', '!=', $original->id)->with('activeStockOffers')->get()
            ->filter(fn ($part) => $this->qualifiesOrderingVariant($original, $part))->map(function ($part) use ($quantity, $original) {
                $offers = $part->activeStockOffers->filter(fn ($offer) => $offer->is_verified
                    && ! str_contains(strtoupper((string) $offer->lot_code), 'DEMO')
                    && ! str_contains(strtoupper((string) $offer->supplier_code), 'DEMO')
                    && $offer->quantity > 0);
                $providers = [];
                if (config('harvest.mouser_show_on_site')) {
                    $providers[] = 'mouser';
                }
                if (config('harvest.digikey.show_on_site')) {
                    $providers[] = 'digikey';
                }
                $snapshots = DB::table('distributor_inventory')->where('part_id', $part->id)
                    ->whereIn('provider', $providers)->get()->map(function ($row) {
                        return ['provider' => $row->provider, 'quantity' => $row->quantity === null ? null : (int) $row->quantity,
                            'moq' => $row->moq === null ? null : (int) $row->moq, 'checked_at' => $row->checked_at,
                            'fresh' => Carbon::parse($row->checked_at)->between(now()->subDay(), now())];
                    });
                $local = (int) ($offers->filter(fn ($offer) => $offer->moq <= $quantity)->max('quantity') ?? 0);
                $fresh = $snapshots->filter(fn ($row) => $row['fresh'] && $row['quantity'] !== null);
                $external = (int) ($fresh->filter(fn ($row) => $row['moq'] !== null && $row['moq'] <= $quantity)->max('quantity') ?? 0);
                $reported = (int) ($fresh->max('quantity') ?? 0);
                $rank = $local >= $quantity ? 0 : ($external >= $quantity ? 1 : (max($local, $reported) > 0 ? 2 : 3));

                return ['part_id' => $part->id, 'part_number' => $part->part_number, 'manufacturer' => $part->manufacturer,
                    'stock' => $offers->sum('quantity'), 'lead_time_days' => $offers->min('lead_time_days'),
                    'distributor_inventory' => $snapshots->values()->all(), 'rank' => $rank, 'coverage' => max($local, $external),
                    'spec_comparison' => $this->publicSpecComparison($original, $part)];
            })->sortBy([['rank', 'asc'], ['coverage', 'desc'], ['part_id', 'asc']])->values()->all();
    }

    /**
     * @return array<string, array{original: string|null, candidate: string|null, status: string}>
     */
    public function publicSpecComparison(Part $original, Part $candidate): array
    {
        $visible = function (Part $part): array {
            if (strcasecmp((string) $part->specs_source, 'DigiKey') === 0 && ! config('harvest.digikey.show_on_site')) {
                return [];
            }
            if (strcasecmp((string) $part->specs_source, 'Mouser') === 0 && ! config('harvest.mouser_show_on_site')) {
                return [];
            }

            return $this->normalizeSpecs($part->specifications ?? []);
        };
        $a = $visible($original);
        $b = $visible($candidate);
        $rows = [];
        foreach (array_unique(array_merge(array_keys($a), array_keys($b))) as $key) {
            $rows[$key] = ['original' => $a[$key] ?? null, 'candidate' => $b[$key] ?? null,
                'status' => ! isset($a[$key], $b[$key]) ? 'Not published' : ($this->normalizeValue($a[$key]) === $this->normalizeValue($b[$key]) ? 'Same listed value' : 'Review difference')];
        }

        return $rows;
    }

    /**
     * @return list<string>
     */
    public function orderingNumbers(Part $original): array
    {
        $key = $this->orderingKey($original);
        $base = explode('|', $key, 2)[1];
        $numbers = array_unique([$base, $base.'TR', $base.'R', $base.'T',
            str_replace('#PBF', '#TRPBF', $base), str_replace('-I/MS', 'T-I/MS', $base)]);

        return array_values(array_filter($numbers, fn ($number) => $this->orderingKey(new Part(['part_number' => $number, 'manufacturer' => $original->manufacturer])) === $key));
    }

    public function qualifiesOrderingVariant(Part $original, Part $part): bool
    {
        if (! $this->isIc($original) || $original->category !== $part->category || strcasecmp($original->part_number, $part->part_number) === 0) {
            return false;
        }
        if ($this->orderingKey($part) !== $this->orderingKey($original)) {
            return false;
        }
        $a = $this->normalizeSpecs($original->specifications ?? []);
        $b = $this->normalizeSpecs($part->specifications ?? []);
        if (! isset($a['package case'], $b['package case']) || $this->normalizeValue($a['package case']) !== $this->normalizeValue($b['package case'])) {
            return false;
        }
        foreach (array_intersect_key($a, $b) as $field => $value) {
            if ($this->normalizeValue($value) !== $this->normalizeValue($b[$field])) {
                return false;
            }
        }

        return true;

    }

    public function orderingKey(Part $part): string
    {
        $maker = PartHarvester::makerKey($part->manufacturer);
        $mpn = strtoupper(trim($part->part_number));
        // Only strip a known manufacturer-specific ordering suffix.
        if (str_starts_with($maker, 'stmicroelectronics') && str_starts_with($mpn, 'STM32')) {
            $mpn = preg_replace('/TR$/', '', $mpn);
        }
        // Narrow family-specific exclusions; not a general suffix-stripping rule.
        if (str_starts_with($maker, 'texasinstruments')) {
            $mpn = preg_replace('/^(UCC27523DGN)R$/', '$1', $mpn);
            $mpn = preg_replace('/^(TPS7A5301RPS|OPA593DNT|TLV3011AIDCK)[RT]$/', '$1', $mpn);
        }
        if (str_starts_with($maker, 'analogdevices') || str_starts_with($maker, 'maxim')) {
            $mpn = preg_replace('/^(MAX(?:4132|3232|202)[A-Z0-9]+\+)T$/', '$1', $mpn);
            $mpn = preg_replace('/^(LTC(?:2273|2493)[A-Z0-9]+)#TRPBF$/', '$1#PBF', $mpn);
        }
        if (str_starts_with($maker, 'microchip')) {
            $mpn = preg_replace('/^(MCP6546)T(-I\/MS)$/', '$1$2', $mpn);
        }

        return $maker.'|'.$mpn;
    }

    /**
     * @param  array<string, string>  $a
     * @param  array<string, string>  $b
     */
    private function firmwareCompatible(Part $original, Part $candidate, array $a, array $b): bool
    {
        // Address-sensitive serial devices require explicit evidence, not an inferred address.
        $interface = implode(' ', array_intersect_key($a, array_flip(['data interface', 'memory interface', 'interface'])));
        if (preg_match('/i\s*[²2]\s*c|two.wire|smbus/i', $interface)
            && ! preg_match('/microcontrollers?|mcu/i', $original->category)) {
            return isset($a['i2c address'], $b['i2c address'])
                && $this->normalizeValue($a['i2c address']) === $this->normalizeValue($b['i2c address']);
        }
        // MCP3422/3/4 ordering codes can encode factory address options.
        if (preg_match('/^MCP342[234]/i', $original->part_number) || preg_match('/^MCP342[234]/i', $candidate->part_number)) {
            return false;
        }

        return true;
    }

    /**
     * @return list<string>
     */
    private function requiredSpecs(Part $original): array
    {
        return match (true) {
            (bool) preg_match('/microcontrollers?|mcu/i', $original->category) => ['core processor', 'program memory size', 'ram size', 'speed', 'number of i o', 'voltage supply vcc vdd', 'connectivity', 'package case'],
            (bool) preg_match('/gate drivers?/i', $original->category) => ['driven configuration', 'number of drivers', 'gate type', 'voltage supply', 'current peak output source sink', 'input type', 'package case'],
            (bool) preg_match('/ldo|linear voltage regulator/i', $original->category) => ['output configuration', 'output type', 'voltage input max', 'voltage output min fixed', 'current output', 'voltage dropout max', 'package case'],
            (bool) preg_match('/operational amplifiers|op amps/i', $original->category) => ['amplifier type', 'number of circuits', 'output type', 'slew rate', 'gain bandwidth product', 'voltage input offset', 'voltage supply span min', 'voltage supply span max', 'package case'],
            (bool) preg_match('/logic gates/i', $original->category) => ['logic type', 'number of circuits', 'number of inputs', 'voltage supply', 'current output high low', 'logic level low', 'logic level high', 'max propagation delay v max cl', 'package case'],
            (bool) preg_match('/nor flash|eeprom/i', $original->category) => ['memory type', 'memory format', 'technology', 'memory size', 'memory organization', 'memory interface', 'voltage supply', 'package case'],
            (bool) preg_match('/rs-232|rs-485|can interface/i', $original->category) => ['type', 'protocol', 'number of drivers receivers', 'duplex', 'data rate', 'voltage supply', 'package case'],
            (bool) preg_match('/analog to digital converters|\badc\b/i', $original->category) => ['number of bits', 'sampling rate per second', 'number of inputs', 'input type', 'data interface', 'configuration', 'architecture', 'reference type', 'voltage supply analog', 'voltage supply digital', 'package case'],
            (bool) preg_match('/digital to analog converters|\bdac\b/i', $original->category) => ['number of bits', 'number of d a converters', 'settling time', 'output type', 'data interface', 'reference type', 'architecture', 'voltage supply analog', 'voltage supply digital', 'package case'],
            (bool) preg_match('/comparators/i', $original->category) => ['type', 'number of elements', 'output type', 'voltage supply single dual', 'voltage input offset max', 'propagation delay max', 'package case'],
            (bool) preg_match('/switching voltage regulators/i', $original->category) => ['function', 'output configuration', 'topology', 'output type', 'number of outputs', 'voltage input min', 'voltage input max', 'voltage output min fixed', 'current output', 'frequency switching', 'synchronous rectifier', 'package case'],
            default => [],
        };
    }

    /**
     * @param  array{different: array<string, mixed>}  $comparison
     */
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
                if (! preg_match('/^(\d+(?:\.\d+)?)\s*([KMG])(?:B|\s*x\s*8)(?:\s*\(\d+[KMG]\s*x\s*8\))?$/i', trim($v), $m)) {
                    return null;
                }

                return (float) $m[1] * match (strtoupper($m[2])) {
                    'K' => 1024, 'M' => 1048576, 'G' => 1073741824, default => throw new \LogicException('Unexpected memory unit')
                };
            };
            $a = $parse($original);
            $b = $parse($candidate);

            return $a !== null && $b !== null && $b >= $a;
        }
        if ($key === 'operating temperature') {
            $parse = function (string $v): ?array {
                if (! preg_match('/^(-?\d+(?:\.\d+)?)\s*°C\s*(?:~|–|to)\s*(-?\d+(?:\.\d+)?)\s*°C\s*(?:\((TA|TJ|TC)\))?$/iu', trim($v), $m)) {
                    return null;
                }

                return [(float) $m[1], (float) $m[2], strtoupper($m[3] ?? '')];
            };
            $a = $parse($original);
            $b = $parse($candidate);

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

    /**
     * @return list<float>|null
     */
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
        if (isset($m[3], $m[4]) && $m[3] !== '') {
            $values[] = $convert($m[3], $m[4]);
            if ($values[0] > $values[1]) {
                return null;
            }
        }

        return $values;
    }

    /**
     * @param  array<string, mixed>  $specs
     */
    public function packageKey(array $specs): string
    {
        $package = $this->normalizeSpecs($specs)['package case'] ?? '';

        return hash('sha256', $this->normalizeValue($package));
    }

    private function normalizeValue(string $value): string
    {
        return Str::of($value)->lower()->replaceMatches('/\s+/', ' ')->trim()->toString();
    }
}
