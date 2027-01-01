<?php

namespace App\Console\Commands;

use App\Services\Medhoryn\LocalReplyModel;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class MedhorynEvaluateReplyModel extends Command
{
    protected $signature = 'medhoryn:evaluate-reply-model {--persist}';
    protected $description = 'Evaluate local reply learning in shadow mode without activating a model';

    public function handle(LocalReplyModel $learner): int
    {
        if (! config('medhoryn.enabled') || ! config('medhoryn.reply_excerpt_enabled')) {
            $this->warn('Engine and authorized excerpt collection must be enabled.');
            return self::SUCCESS;
        }
        $rows = DB::table('medhoryn_reply_reviews')->whereNotNull('evidence_excerpt')
            ->whereIn('status', ['unsubscribe', 'genuine_reply', 'confirmed_rfq', 'hard_bounce', 'confirmed_departure'])
            ->orderByDesc('id')->limit(2500)->get(['contact_id', 'evidence_excerpt', 'status']);
        $train = [];
        $holdout = [];
        foreach ($rows as $row) {
            $example = ['text' => (string) $row->evidence_excerpt, 'label' => (string) $row->status];
            if ((int) $row->contact_id % 5 === 0) {
                $holdout[] = $example;
            } elseif (count($train) < 2000) {
                $train[] = $example;
            }
        }
        if (count($train) < 50 || count($holdout) < 20) {
            $this->warn('Insufficient reviewed examples for evaluation.');
            return self::SUCCESS;
        }
        $model = $learner->train($train);
        $metrics = [];
        foreach ($holdout as $example) {
            $label = $example['label'];
            $metrics[$label] ??= ['total' => 0, 'correct' => 0, 'abstained' => 0];
            $prediction = $learner->predict($model, $example['text']);
            $metrics[$label]['total']++;
            $metrics[$label]['correct'] += (int) ($prediction === $label);
            $metrics[$label]['abstained'] += (int) ($prediction === null);
        }
        $this->table(['Class', 'Total', 'Correct', 'Abstained'], collect($metrics)->map(fn ($m, $label) => [$label, $m['total'], $m['correct'], $m['abstained']])->values()->all());
        if ($this->option('persist')) {
            $payload = json_encode($model, JSON_THROW_ON_ERROR);
            $report = json_encode($metrics, JSON_THROW_ON_ERROR);
            DB::table('medhoryn_model_versions')->insertOrIgnore([
                'fingerprint' => hash('sha256', $payload.':'.$report.':'.count($train).':'.count($holdout)),
                'algorithm' => 'multinomial_nb_v1',
                'status' => 'shadow',
                'encrypted_model' => \Illuminate\Support\Facades\Crypt::encryptString($payload),
                'metrics' => $report,
                'training_count' => count($train),
                'evaluation_count' => count($holdout),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        $this->info('Shadow evaluation only. No model activated.');
        return self::SUCCESS;
    }
}
