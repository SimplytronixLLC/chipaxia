<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class MedhorynCompareReplyModels extends Command
{
    protected $signature = 'medhoryn:compare-reply-models';
    protected $description = 'Report recent shadow model metrics without promoting any model';

    public function handle(): int
    {
        if (! config('medhoryn.enabled')) {
            return self::SUCCESS;
        }
        $versions = DB::table('medhoryn_model_versions')->orderByDesc('id')->limit(10)
            ->get(['id', 'algorithm', 'status', 'metrics', 'training_count', 'evaluation_count']);
        $report = [];
        foreach ($versions as $version) {
            $metrics = json_decode((string) $version->metrics, true, 512, JSON_THROW_ON_ERROR);
            $total = $correct = $abstained = 0;
            foreach ($metrics as $label => $counts) {
                $total += (int) $counts['total'];
                $correct += (int) $counts['correct'];
                $abstained += (int) $counts['abstained'];
                $report[] = [$version->id, $label, $counts['total'], $counts['correct'], $counts['abstained']];
            }
            $report[] = [$version->id, 'ALL', $total, $correct, $abstained];
        }
        $this->table(['Version', 'Class', 'Evaluated', 'Correct', 'Abstained'], $report);
        $this->warn('Historical evaluation cohorts may differ. These metrics alone do not establish improvement. No model promoted.');
        return self::SUCCESS;
    }
}
