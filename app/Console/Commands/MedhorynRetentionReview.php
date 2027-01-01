<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class MedhorynRetentionReview extends Command
{
    protected $signature = 'medhoryn:retention-review';
    protected $description = 'List historical source attachments eligible for retention review without deleting files';

    public function handle(): int
    {
        if (! config('medhoryn.enabled')) {
            $this->warn('MEDHORYN is disabled.');
            return self::SUCCESS;
        }
        $days = max(30, (int) config('medhoryn.attachment_retention_days', 365));
        $eligible = DB::table('medhoryn_attachment_inventory as a')
            ->whereNotNull('a.storage_path')
            ->whereIn('a.status', ['extracted_review', 'pdf_text_review'])
            ->where('a.updated_at', '<=', now()->subDays($days))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('medhoryn_attachment_rows as r')->whereColumn('r.attachment_id', 'a.id'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('medhoryn_attachment_rows as r')->whereColumn('r.attachment_id', 'a.id')->whereNotIn('r.status', ['approved', 'rejected']))
            ->orderBy('a.id')->limit(100)->get(['a.id', 'a.bytes', 'a.updated_at']);
        $this->table(['Attachment ID', 'Registered bytes', 'Last update'], $eligible->map(fn ($r) => [$r->id, $r->bytes, $r->updated_at])->all());
        $this->info('Review candidates only; no files or records deleted. Maximum 100 candidates.');
        return self::SUCCESS;
    }
}
