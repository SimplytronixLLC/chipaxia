<?php

namespace App\Jobs;

use App\Models\PartEnrichment;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class EnrichPartJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(public int $partEnrichmentId) {}

    public function handle(): void
    {
        $part = PartEnrichment::find($this->partEnrichmentId);

        if (! $part) {
            return;
        }

        $part->update(['status' => 'processing']);

        try {
            // TODO: Replace with your PDF/datasheet extractor & OEM excess lookup service.
            // Keep this idempotent so retries don't duplicate replacement entries.
            $part->forceFill([
                'status' => 'enriched',
                'source_type' => $part->source_type ?? 'pdf_datasheet',
                'enriched_at' => now(),
                'is_indexable' => $part->qualifiesForIndexing(),
            ])->save();
        } catch (Throwable $e) {
            $part->update(['status' => 'failed']);
            Log::warning('Chipaxia part enrichment failed', [
                'part_id' => $part->id,
                'mpn' => $part->mpn,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }
}