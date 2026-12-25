<?php

namespace App\Console\Commands;

use App\Models\PartCandidate;
use App\Services\HarvestCandidateValidator;
use Illuminate\Console\Command;

class ValidateHarvestCandidates extends Command
{
    protected $signature = 'chipaxia:validate-harvest {--limit=20}';
    protected $description = 'Preview publication eligibility without modifying candidates or catalog';

    public function handle(HarvestCandidateValidator $validator): int
    {
        $limit = max(1, min(500, (int) $this->option('limit')));
        $checked = $eligible = 0;
        foreach (PartCandidate::where('status', 'pending')->where('source', 'mouser')->lazyById(200) as $candidate) {
            $raw = json_decode($candidate->raw_data, true);
            if (empty($raw['DigiKey']['specs'])) continue;
            if ($checked >= $limit) break;
            $result = $validator->inspect($candidate);
            $checked++;
            if ($result['eligible']) $eligible++;
            $this->line($candidate->part_number.' | '.($result['eligible'] ? 'Eligible' : implode('; ', $result['reasons'])).' | '.count($result['specs']).' specs');
        }
        $this->info("Checked: {$checked}; eligible: {$eligible}; review: ".($checked - $eligible).'. Preview only.');
        return self::SUCCESS;
    }
}
