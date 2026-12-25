<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Part;
use App\Models\PartCandidate;
use App\Services\CatalogImportService;
use App\Services\DatasheetReader;
use App\Services\DigiKeyClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Throwable;

class PartCandidateController extends Controller
{
    public function index(CatalogImportService $importer, DatasheetReader $reader): Response
    {
        return Inertia::render('Admin/Candidates/Index', [
            'candidates' => PartCandidate::where('status', 'pending')
                ->oldest('id')
                ->paginate(30)
                ->through(function (PartCandidate $candidate) use ($importer, $reader) {
                    $raw = json_decode($candidate->raw_data, true) ?: [];

                    return [
                        // Another maker, or a brand since bought, may use the same number.
                        'also_listed_under' => Part::where('part_number', $candidate->part_number)->pluck('manufacturer'),
                        ...$candidate->only(['id', 'source', 'manufacturer', 'part_number', 'category', 'description']),
                        'suggestions' => collect($importer->siblingSpecs($candidate))
                            ->concat($raw['DatasheetSuggestions'] ?? [])
                            ->concat($reader->suggest((string) $candidate->description))
                            ->unique('name')
                            ->reject(fn (array $s) => array_key_exists($s['name'], $importer->candidateSpecs($candidate)))
                            ->values(),
                        'digikey' => $raw['DigiKey']['specs'] ?? null,
                        'digikey_publishes' => (bool) config('harvest.digikey.show_on_site'),
                        'image_url' => $raw['ImagePath'] ?? null,
                        'datasheet_url' => $raw['DataSheetUrl'] ?? null,
                        'source_url' => $raw['ProductDetailUrl'] ?? null,
                        'specs' => collect($importer->candidateSpecs($candidate))
                            ->map(fn (string $value, string $name) => "{$name}: {$value}")
                            ->values(),
                    ];
                }),
        ]);
    }

    public function update(Request $request, CatalogImportService $importer): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'max:30'],
            'ids.*' => ['integer'],
            'status' => ['required', Rule::in(['approved', 'rejected'])],
        ]);

        $skipped = 0;

        $done = DB::transaction(function () use ($data, $importer, &$skipped) {
            // Only pending rows, so a second click cannot publish twice.
            $candidates = PartCandidate::whereIn('id', $data['ids'])
                ->where('status', 'pending')
                ->lockForUpdate()
                ->get();

            foreach ($candidates as $candidate) {
                // Without specs it stays in the queue.
                if ($data['status'] === 'approved' && $importer->candidateSpecs($candidate) === []) {
                    $skipped++;

                    continue;
                }

                if ($data['status'] === 'approved') {
                    $importer->publishCandidate($candidate);
                }

                $candidate->forceFill(['status' => $data['status']])->save();
            }

            return $candidates->count() - $skipped;
        });

        $note = $skipped ? " {$skipped} left in the queue: no specs." : '';

        Inertia::flash('toast', ['type' => $skipped ? 'warning' : 'success', 'message' => "{$done} {$data['status']}.{$note}"]);

        return back();
    }

    public function digikey(Request $request, DigiKeyClient $client): RedirectResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array', 'max:30'], 'ids.*' => ['integer']])['ids'];
        $found = 0;

        try {
            foreach (PartCandidate::whereIn('id', $ids)->where('status', 'pending')->get() as $candidate) {
                $found += $client->lookup($candidate) ? 1 : 0;
            }
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['datasheet' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "DigiKey had specs for {$found} of ".count($ids).'.']);

        return back();
    }

    /** Reads one datasheet, from an uploaded PDF or the link that came with the part. */
    public function datasheet(Request $request, PartCandidate $candidate, DatasheetReader $reader): RedirectResponse
    {
        $request->validate(['pdf' => ['nullable', 'file', 'mimes:pdf', 'max:51200']]);

        $raw = json_decode($candidate->raw_data, true) ?: [];
        $temporary = null;

        try {
            if ($file = $request->file('pdf')) {
                $path = $file->getRealPath();
            } else {
                $path = $temporary = tempnam(sys_get_temp_dir(), 'ds');
                file_put_contents($path, $this->download((string) ($raw['DataSheetUrl'] ?? '')));
            }

            $suggestions = $reader->suggest($reader->text($path));
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['datasheet' => "{$candidate->part_number}: {$e->getMessage()}"]);
        } finally {
            if ($temporary) {
                @unlink($temporary);
            }
        }

        $raw['DatasheetSuggestions'] = $suggestions;
        $candidate->update(['raw_data' => json_encode($raw, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)]);

        if ($suggestions === []) {
            throw ValidationException::withMessages(['datasheet' => "{$candidate->part_number}: nothing clear enough to suggest. Add specs by hand."]);
        }

        return back();
    }

    /** A refusal is final: the admin can download the file and upload it instead. */
    private function download(string $url): string
    {
        if (! str_starts_with($url, 'https://')) {
            throw new RuntimeException('No usable datasheet link. Upload the PDF.');
        }

        try {
            $response = Http::timeout(120)->withOptions(['allow_redirects' => ['protocols' => ['https']]])->get($url);
        } catch (Throwable $e) {
            report($e);

            throw new RuntimeException('Download failed ('.Str::limit($e->getMessage(), 120).'). Upload the PDF instead.');
        }

        $body = $response->body();

        if ($response->failed() || ! str_starts_with($body, '%PDF') || strlen($body) > 50 * 1024 * 1024) {
            throw new RuntimeException('The site did not return a PDF (HTTP '.$response->status().'). Download it in your browser and upload it.');
        }

        return $body;
    }

    /** Specs typed in by an admin, one "Name: value" per line. */
    public function specs(Request $request, PartCandidate $candidate): RedirectResponse
    {
        $text = $request->validate(['specs' => ['required', 'string', 'max:4000']])['specs'];

        preg_match_all('/^\h*([^:\r\n]+?)\h*:\h*(\S[^\r\n]*?)\h*$/m', $text, $lines, PREG_SET_ORDER);

        if ($lines === []) {
            throw ValidationException::withMessages(['specs' => 'Write one spec per line as Name: value.']);
        }

        $raw = json_decode($candidate->raw_data, true) ?: [];

        foreach ($lines as [, $name, $value]) {
            $raw['ProductAttributes'][] = ['AttributeName' => $name, 'AttributeValue' => $value];
        }

        $candidate->update(['raw_data' => json_encode($raw, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)]);

        return back();
    }
}
