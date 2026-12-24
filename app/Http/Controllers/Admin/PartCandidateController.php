<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Part;
use App\Models\PartCandidate;
use App\Services\CatalogImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PartCandidateController extends Controller
{
    public function index(CatalogImportService $importer): Response
    {
        return Inertia::render('Admin/Candidates/Index', [
            'candidates' => PartCandidate::where('status', 'pending')
                ->oldest('id')
                ->paginate(30)
                ->through(function (PartCandidate $candidate) use ($importer) {
                    $raw = json_decode($candidate->raw_data, true) ?: [];

                    return [
                        // Another maker, or a brand since bought, may use the same number.
                        'also_listed_under' => Part::where('part_number', $candidate->part_number)->pluck('manufacturer'),
                        ...$candidate->only(['id', 'source', 'manufacturer', 'part_number', 'category', 'description']),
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
