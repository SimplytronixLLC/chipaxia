<?php

namespace App\Console\Commands;

use App\Services\Medhoryn\LocalPdfTextExtractor;
use App\Services\Medhoryn\LocalPdfPageCounter;
use App\Services\Medhoryn\PdfCatalogueCandidates;
use App\Services\Medhoryn\PdfExtractionReadiness;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class MedhorynProcessPdf extends Command
{
    protected $signature = 'medhoryn:process-pdf';
    protected $description = 'Extract one historical PDF for review';

    public function handle(LocalPdfTextExtractor $extractor, PdfExtractionReadiness $readiness, PdfCatalogueCandidates $candidates, LocalPdfPageCounter $counter): int
    {
        if (! config('medhoryn.enabled') || ! config('medhoryn.historical_sync') || ! config('medhoryn.pdf_extraction_enabled') || ! $readiness->check()['ready']) {
            return self::SUCCESS;
        }
        $lock = Cache::lock('medhoryn:pdf', 300);
        if (! $lock->get()) {
            return self::SUCCESS;
        }
        try {
            $record = DB::table('medhoryn_attachment_inventory')->where('status', 'pdf_queued')->orderBy('updated_at')->orderBy('id')->first();
            if ($record === null) {
                return self::SUCCESS;
            }
            try {
                $path = (string) $record->storage_path;
                if (! preg_match('#^medhoryn/attachments/[a-f0-9]{64}$#D', $path)) {
                    throw new RuntimeException('Invalid PDF path.');
                }
                $disk = Storage::disk('local');
                $total = (int) ($record->pdf_page_count ?? $counter->count($disk->path($path)));
                $first = (int) $record->pdf_next_page;
                $count = min(20, $total - $first + 1);
                $text = $extractor->extract($disk->path($path), $first, $count);
                if (! $disk->put($path.'.pages-'.$first.'.txt', $text)) {
                    throw new RuntimeException('PDF review storage failed.');
                }
                DB::transaction(function () use ($record, $candidates, $text, $first, $count, $total) {
                foreach ($candidates->find($text) as $index => $candidate) {
                    DB::table('medhoryn_attachment_rows')->insertOrIgnore([
                        'attachment_id' => $record->id,
                        'row_number' => ($first - 1) * 1000 + $index + 1,
                        'source_line' => $candidate['line'],
                        'part_number' => $candidate['part_number'],
                        'manufacturer' => $candidate['manufacturer'],
                        'quantity' => $candidate['quantity'],
                        'quoted_price_usd' => $candidate['quoted_price_usd'],
                        'candidate_part_id' => $candidate['candidate_part_id'],
                        'catalogue_match_status' => 'candidate_review',
                        'status' => 'review_required',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
                $next = $first + $count;
                DB::table('medhoryn_attachment_inventory')->where('id', $record->id)->update([
                    'pdf_page_count' => $total,
                    'pdf_next_page' => $next,
                    'status' => $next <= $total ? 'pdf_queued' : 'pdf_text_review',
                    'updated_at' => now(),
                ]);
                });
                return self::SUCCESS;
            } catch (\Throwable) {
                $status = 'pdf_failed_review';
            }
            DB::table('medhoryn_attachment_inventory')->where('id', $record->id)->update(['status' => $status, 'updated_at' => now()]);
            return $status === 'pdf_failed_review' ? self::FAILURE : self::SUCCESS;
        } finally {
            $lock->release();
        }
    }
}
