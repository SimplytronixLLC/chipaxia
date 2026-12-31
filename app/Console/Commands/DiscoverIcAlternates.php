<?php

namespace App\Console\Commands;

use App\Models\Part;
use App\Services\AlternateDiscoveryService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class DiscoverIcAlternates extends Command
{
    protected $signature = 'chipaxia:discover-ic-alternates {--part= : Discover alternatives for one exact MPN} {--limit=50 : Maximum original catalog rows per run} {--candidate-limit=2 : Maximum retained candidates per original part (cap 2)} {--after-id=0 : Resume after this catalog ID} {--pending : Skip recently processed unchanged originals} {--external-import : Search and import eligible missing alternatives} {--source=both : External provider} {--ordering : Discover ordering variants instead of engineering candidates}';

    protected $description = 'Automatically discover and rank IC alternate candidates in the local catalog';

    public function handle(AlternateDiscoveryService $discovery): int
    {
        $lock = Cache::lock('chipaxia:ic-discovery-batch', 3600);
        if (! $lock->get()) {
            $this->warn('Another discovery batch is running.');

            return self::FAILURE;
        }
        try {
            return $this->runBatch($discovery);
        } finally {
            $lock->release();
        }
    }

    private function runBatch(AlternateDiscoveryService $discovery): int
    {
        if ($this->option('ordering') && ! $this->option('external-import')) {
            $this->error('Ordering batch requires --external-import.');

            return self::FAILURE;
        }
        if ($this->option('external-import')) {
            $source = $this->option('source');
            if (! in_array($source, ['both', 'mouser', 'digikey'], true)
                || ($source !== 'digikey' && ! config('harvest.mouser_show_on_site'))
                || ($source !== 'mouser' && ! config('harvest.digikey.show_on_site'))) {
                $this->error('External import requires a valid source and provider permissions.');

                return self::FAILURE;
            }
        }
        $scanned = 0;
        $created = 0;
        $updated = 0;
        $rejected = [];

        $parts = Part::query();
        if ($mpn = trim((string) $this->option('part'))) {
            $parts->where('part_number', $mpn);
        }

        if ($this->option('pending') && ! $this->option('part')) {
            $parts->whereNotExists(function ($query) {
                $query->selectRaw('1')->from('ic_discovery_progress as p')
                    ->whereColumn('p.part_id', 'parts.id')
                    ->where('p.rules_version', $this->progressVersion())
                    ->where('p.retry_at', '>', now())
                    ->where(function ($q) {
                        $q->where('p.outcome', 'failed')
                            ->orWhereColumn('p.source_updated_at', '>=', 'parts.updated_at');
                    });
            });
        }

        $found = false;
        $lastId = (int) $this->option('after-id');
        $batch = $parts->where('id', '>', $lastId)->orderBy('id')->limit(max(1, min($this->option('external-import') ? 10 : 500, (int) $this->option('limit'))))->get();
        $bar = $this->output->createProgressBar($batch->count());
        $bar->start();
        foreach ($batch as $part) {
            $found = true;
            try {
                if ($this->option('ordering')) {
                    $numbers = $discovery->eligible($part) ? $discovery->orderingNumbers($part) : [];
                    $numbers = array_filter($numbers, fn ($number) => strcasecmp($number, $part->part_number) !== 0);
                    if ($numbers) {
                        $exit = $this->call('chipaxia:discover-external-alternates', [
                            'part' => $part->part_number, '--part-id' => $part->id,
                            '--source' => $this->option('source'), '--import' => true, '--ordering' => true,
                        ]);
                        if ($exit !== self::SUCCESS) {
                            throw new \RuntimeException('Ordering discovery incomplete');
                        }
                    }
                    $this->recordProgress($part, $numbers ? 'processed' : 'unsupported', 30);
                    $lastId = $part->id;
                    $bar->advance();

                    continue;
                }
                $result = DB::transaction(function () use ($discovery, $part) {
                    $result = $discovery->discoverFor($part, (int) $this->option('candidate-limit'));
                    $outcome = ($result['created'] + $result['updated']) > 0 ? 'matched' : 'no_candidate';
                    if (! $this->option('external-import')) {
                        $this->recordProgress($part, $outcome, 30);
                    }

                    return $result;
                });
                if ($this->option('external-import')) {
                    if ($discovery->hasDiscoveryEvidence($part) && ($result['created'] + $result['updated']) < 2) {
                        $this->newLine();
                        $exit = $this->call('chipaxia:discover-external-alternates', [
                            'part' => $part->part_number, '--part-id' => $part->id,
                            '--source' => $this->option('source'), '--import' => true,
                        ]);
                        if ($exit !== self::SUCCESS) {
                            throw new \RuntimeException('External discovery incomplete');
                        }
                    }
                    $this->recordProgress($part, $discovery->hasDiscoveryEvidence($part) ? 'processed' : 'missing_evidence', 30);
                }
            } catch (\Throwable $e) {
                report($e);
                $this->recordProgress($part, 'failed', 1);
                $this->newLine();
                $this->error('Discovery failed for part ID '.$part->id.'; retry after 24 hours.');

                return self::FAILURE;
            }
            $scanned += $result['scanned'];
            $created += $result['created'];
            $updated += $result['updated'];
            foreach ($result['rejected'] ?? [] as $reason => $count) {
                $rejected[$reason] = ($rejected[$reason] ?? 0) + $count;
            }
            $lastId = $part->id;
            $bar->advance();
        }
        $bar->finish();
        $this->newLine();
        $this->info("Resume with --after-id={$lastId}");

        if (! $found && $this->option('part')) {
            $this->error('The requested MPN was not found in the catalog.');

            return self::FAILURE;
        }

        $this->info("Scanned {$scanned} possible ICs; {$created} candidates created; {$updated} refreshed.");
        foreach ($rejected as $reason => $count) {
            $this->line("Rejected {$reason}: {$count}");
        }
        $this->comment('All results remain candidates for engineering review. No verified replacements were created.');

        return self::SUCCESS;
    }

    private function progressVersion(): string
    {
        if ($this->option('ordering')) {
            return 'v78-ordering-'.$this->option('source');
        }

        return $this->option('external-import') ? 'v541-external-'.$this->option('source') : 'v4';
    }

    private function recordProgress(Part $part, string $outcome, int $days): void
    {
        DB::table('ic_discovery_progress')->updateOrInsert(
            ['part_id' => $part->id, 'rules_version' => $this->progressVersion()],
            ['outcome' => $outcome, 'retry_at' => now()->addDays($days), 'source_updated_at' => $part->updated_at]
        );
    }
}
