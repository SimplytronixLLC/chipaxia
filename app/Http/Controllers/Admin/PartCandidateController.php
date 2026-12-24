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
use Inertia\Inertia;
use Inertia\Response;

class PartCandidateController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Admin/Candidates/Index', [
            'candidates' => PartCandidate::where('status', 'pending')
                ->oldest('id')
                ->paginate(30)
                ->through(function (PartCandidate $candidate) {
                    $raw = json_decode($candidate->raw_data, true) ?: [];

                    return [
                        // Another maker, or a brand since bought, may use the same number.
                        'also_listed_under' => Part::where('part_number', $candidate->part_number)->pluck('manufacturer'),
                        ...$candidate->only(['id', 'source', 'manufacturer', 'part_number', 'category', 'description']),
                        'image_url' => $raw['ImagePath'] ?? null,
                        'datasheet_url' => $raw['DataSheetUrl'] ?? null,
                        'source_url' => $raw['ProductDetailUrl'] ?? null,
                        'specs' => collect($raw['ProductAttributes'] ?? [])
                            ->map(fn ($a) => ($a['AttributeName'] ?? '').': '.($a['AttributeValue'] ?? ''))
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

        $done = DB::transaction(function () use ($data, $importer) {
            // Only pending rows, so a second click cannot publish twice.
            $candidates = PartCandidate::whereIn('id', $data['ids'])
                ->where('status', 'pending')
                ->lockForUpdate()
                ->get();

            foreach ($candidates as $candidate) {
                if ($data['status'] === 'approved') {
                    $importer->publishCandidate($candidate);
                }

                $candidate->forceFill(['status' => $data['status']])->save();
            }

            return $candidates->count();
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$done} {$data['status']}."]);

        return back();
    }
}
