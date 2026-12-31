<?php

namespace App\Console\Commands;

use App\Models\AlternateCandidate;
use App\Models\Part;
use App\Services\AlternateDiscoveryService;
use Illuminate\Console\Command;

class PilotIcAlternates extends Command
{
    protected $signature = 'chipaxia:pilot-ic-alternates {--external : Search distributors when fewer than two internal candidates qualify}';

    protected $description = 'Test alternate discovery on 50 randomly sampled ICs';

    public function handle(AlternateDiscoveryService $discovery): int
    {
        $categories = ['ARM Microcontrollers - MCU', 'Gate Drivers', 'LDO Voltage Regulators', 'Operational Amplifiers - Op Amps', 'Logic Gates', 'NOR Flash', 'RS-232 Interface IC', 'Analog to Digital Converters - ADC', 'Power Management Specialised - PMIC', 'Analog Comparators'];
        $rows = [];
        $path = storage_path('logs/ic-alternate-pilot-'.now()->format('Ymd-His').'.json');
        foreach ($categories as $category) {
            $parts = Part::where('category', $category)->whereNotNull('specifications')->inRandomOrder()->limit(5)->get();
            foreach ($parts as $part) {
                $this->info($part->part_number.' | '.$category);
                $row = ['id' => $part->id, 'mpn' => $part->part_number, 'manufacturer' => $part->manufacturer, 'category' => $category];
                try {
                    $row['discovery'] = $discovery->discoverFor($part, 2);
                    $row['candidates'] = AlternateCandidate::where('original_part_id', $part->id)->where('status', 'candidate')->where('discovery_method', 'catalog_similarity_v4')->where('score', '>=', 85)->with('candidatePart')->orderByDesc('score')->limit(2)->get()->map(fn ($a) => ['mpn' => $a->candidatePart->part_number, 'score' => $a->score, 'compatibility' => $a->compatibility, 'matched' => $a->matched_specs, 'different' => $a->different_specs, 'unknown' => $a->unknown_specs])->all();
                    if ($this->option('external') && count($row['candidates']) < 2) {
                        $row['external_exit'] = $this->call('chipaxia:discover-external-alternates', ['part' => $part->part_number, '--source' => 'both']);
                    }
                } catch (\Throwable $e) {
                    $row['error'] = get_class($e);
                    $this->warn('Part failed; continuing.');
                }
                $rows[] = $row;
                file_put_contents($path, json_encode($rows, JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR));
                $this->line('Completed '.count($rows).'/50; internal candidates: '.count($row['candidates'] ?? []));
            }
        }
        $this->info('Report: '.$path);

        return self::SUCCESS;
    }
}
