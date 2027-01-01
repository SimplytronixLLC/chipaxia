<?php

namespace App\Console\Commands;

use App\Services\Medhoryn\LocalPdfTextExtractor;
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

    public function handle(LocalPdfTextExtractor $extractor, PdfExtractionReadiness $readiness): int
    {
        if (! config('medhoryn.enabled') || ! config('medhoryn.historical_sync') || ! config('medhoryn.pdf_extraction_enabled') || ! $readiness->check()['ready']) {
            return self::SUCCESS;
        }
        $lock = Cache::lock('medhoryn:pdf', 300);
        if (! $lock->get()) {
            return self::SUCCESS;
        }
        try {
            $record = DB::table('medhoryn_attachment_inventory')->where('status', 'pdf_queued')->orderBy('id')->first();
            if ($record === null) {
                return self::SUCCESS;
            }
            try {
                $path = (string) $record->storage_path;
                if (! preg_match('#^medhoryn/attachments/[a-f0-9]{64}$#D', $path)) {
                    throw new RuntimeException('Invalid PDF path.');
                }
                $disk = Storage::disk('local');
                $text = $extractor->extract($disk->path($path));
                if (! $disk->put($path.'.txt', $text)) {
                    throw new RuntimeException('PDF review storage failed.');
                }
                $status = $text === '' ? 'pdf_ocr_review' : 'pdf_text_review';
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
