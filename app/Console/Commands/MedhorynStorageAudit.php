<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class MedhorynStorageAudit extends Command
{
    protected $signature = 'medhoryn:storage-audit {--after=0}';
    protected $description = 'Audit registered attachment files in bounded batches without modifying evidence';

    public function handle(): int
    {
        if (! config('medhoryn.enabled')) {
            return self::SUCCESS;
        }
        $disk = Storage::disk('local');
        $rows = DB::table('medhoryn_attachment_inventory')->whereNotNull('storage_path')
            ->where('id', '>', max(0, (int) $this->option('after')))->orderBy('id')->limit(100)->get();
        $counts = ['verified' => 0, 'missing' => 0, 'invalid' => 0, 'unverified' => 0, 'mismatch' => 0];
        $last = (int) $this->option('after');
        foreach ($rows as $row) {
            $last = (int) $row->id;
            $path = (string) $row->storage_path;
            if (! preg_match('#^medhoryn/attachments/[a-f0-9]{64}$#D', $path)) {
                $counts['invalid']++;
            } elseif (! $disk->exists($path)) {
                $counts['missing']++;
            } elseif (! is_string($row->content_sha256)) {
                $counts['unverified']++;
            } elseif ($disk->size($path) !== (int) $row->bytes || hash_file('sha256', $disk->path($path)) !== $row->content_sha256) {
                $counts['mismatch']++;
            } else {
                $counts['verified']++;
            }
        }
        $this->table(['Outcome', 'Count'], collect($counts)->map(fn ($count, $key) => [$key, $count])->values()->all());
        $this->info('Last audited ID: '.$last.'. No files modified.');
        return self::SUCCESS;
    }
}
