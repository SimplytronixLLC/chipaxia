<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Erp\DolibarrClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class QuotationPdfController extends Controller
{
    private function quote(int $id): \stdClass
    {
        $q = DB::table('sales_quotations')->where('id', $id)->first();
        abort_unless($q !== null, 404);
        abort_unless($q->status === 'approved' && $q->erp_validation_status === 'validated' && $q->external_key && $q->erp_payload, 409);

        return $q;
    }

    private function path(\stdClass $q): string
    {
        abort_unless(preg_match('/^[a-f0-9-]{36}$/D', $q->external_key) === 1, 409);

        return 'private-quotation-pdfs/'.$q->external_key.'.pdf';
    }

    public function generate(Request $request, int $quotation, DolibarrClient $client): RedirectResponse
    {
        $q = $this->quote($quotation);
        abort_unless(config('erp.enabled') && config('erp.writes_enabled'), 503);
        try {
            $result = $client->quotationPdf($q->external_key, json_decode($q->erp_payload, true, 512, JSON_THROW_ON_ERROR));
            $bytes = base64_decode($result['pdf_base64'], true);
            if ($result['proposal_id'] !== (int) $q->erp_proposal_id || ($result['proposal_reference'] ?? null) !== $q->erp_reference
                || $bytes === false || strlen($bytes) > 10485760 || ! str_starts_with($bytes, '%PDF-')
                || ! hash_equals($result['sha256'], hash('sha256', $bytes))) {
                throw new \RuntimeException('PDF verification failed.');
            }
            if (! Storage::disk('local')->put($this->path($q), $bytes)) {
                throw new \RuntimeException('PDF storage failed.');
            }
            DB::table('sales_quotation_events')->insert(['sales_quotation_id' => $quotation, 'actor_id' => $request->user()->id,
                'event' => 'pdf_generated', 'details' => json_encode(['sha256' => $result['sha256'], 'reference' => $q->erp_reference], JSON_THROW_ON_ERROR), 'created_at' => now()]);
        } catch (\Throwable) {
            return back()->withErrors(['pdf' => 'Official PDF generation could not be verified.']);
        }

        return redirect()->route('admin.quotations.index');
    }

    public function show(Request $request, int $quotation): Response
    {
        $q = $this->quote($quotation);
        $disk = Storage::disk('local');
        $path = $this->path($q);
        abort_unless($disk->exists($path), 404);
        $bytes = $disk->get($path);
        $event = DB::table('sales_quotation_events')->where('sales_quotation_id', $quotation)->where('event', 'pdf_generated')->latest('id')->first();
        $details = $event ? json_decode($event->details, true) : [];
        abort_unless(is_string($bytes) && is_string($details['sha256'] ?? null)
            && hash_equals($details['sha256'], hash('sha256', $bytes)) && ($details['reference'] ?? null) === $q->erp_reference, 409);
        $name = preg_replace('/[^A-Za-z0-9._-]/', '_', $q->erp_reference).'.pdf';

        return response($bytes, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline').'; filename="'.$name.'"',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
