<?php

namespace App\Console\Commands;

use App\Models\Part;
use App\Services\AlternateDiscoveryService;
use Illuminate\Console\Command;

class DiscoverIcAlternates extends Command
{
    protected $signature = 'chipaxia:discover-ic-alternates {--part= : Discover alternatives for one exact MPN} {--limit=50 : Maximum original catalog rows per run} {--candidate-limit=200 : Maximum candidates per original part} {--after-id=0 : Resume after this catalog ID}';

    protected $description = 'Automatically discover and rank IC alternate candidates in the local catalog';

    public function handle(AlternateDiscoveryService $discovery): int
    {
        $scanned = 0;
        $created = 0;
        $updated = 0;

        $parts = Part::query();
        if ($mpn = trim((string) $this->option('part'))) {
            $parts->where('part_number', $mpn);
        }

        $found = false;
        $lastId = (int) $this->option('after-id');
        $batch = $parts->where('id', '>', $lastId)->orderBy('id')->limit(max(1, (int) $this->option('limit')))->get();
        $bar = $this->output->createProgressBar($batch->count());
        $bar->start();
        foreach ($batch as $part) {
                $found = true;
                $result = $discovery->discoverFor($part, (int) $this->option('candidate-limit'));
                $scanned += $result['scanned'];
                $created += $result['created'];
                $updated += $result['updated'];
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
        $this->comment('All results remain candidates for engineering review. No verified replacements were created.');

        return self::SUCCESS;
    }
}
