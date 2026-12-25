<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Part;
use App\Models\PartCandidate;
use App\Services\CatalogImportService;
use App\Services\DatasheetReader;
use App\Services\DigiKeyClient;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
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
    /** How many parts one "publish all" click handles. */
    private const BULK_LIMIT = 200;

    public function index(Request $request, CatalogImportService $importer, DatasheetReader $reader): Response
    {
        $search = $request->string('q')->trim()->toString();

        return Inertia::render('Admin/Candidates/Index', [
            'q' => $search,
            'digikeyDefault' => (bool) config('harvest.digikey.show_on_site'),
            // Parts never looked up yet, so a second run does not spend calls twice.
            'digikeyQueue' => $this->pending($search)->where('raw_data', 'not like', '%"DigiKey":%')->pluck('id'),
            'candidates' => $this->pending($search)
                ->paginate(30)
                ->withQueryString()
                ->through(function (PartCandidate $candidate) use ($importer, $reader) {
                    $raw = json_decode($candidate->raw_data, true) ?: [];

                    return [
                        // Another maker, or a brand since bought, may use the same number.
                        'also_listed_under' => Part::where('part_number', $candidate->part_number)->pluck('manufacturer'),
                        ...$candidate->only(['id', 'source', 'manufacturer', 'part_number', 'category', 'description']),
                        'suggestions' => $this->suggestions($candidate, $importer, $reader),
                        'digikey' => $raw['DigiKey']['specs'] ?? null,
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
            'ids' => ['required_without:all', 'array', 'max:30'],
            'ids.*' => ['integer'],
            'all' => ['boolean'],
            'q' => ['nullable', 'string', 'max:100'],
            'include_digikey' => ['boolean'],
            'status' => ['required', Rule::in(['approved', 'rejected'])],
        ]);

        $all = $request->boolean('all');

        // Rejecting is one click from losing the whole queue, so it needs chosen rows.
        if ($all && $data['status'] === 'rejected') {
            throw ValidationException::withMessages(['status' => 'Select the parts to reject.']);
        }

        if ($request->has('include_digikey')) {
            config(['harvest.digikey.show_on_site' => config('harvest.digikey.show_on_site') && $request->boolean('include_digikey')]);
        }

        $query = $all
            ? $this->pending((string) ($data['q'] ?? ''))
            : PartCandidate::where('status', 'pending')->whereIn('id', $data['ids']);

        $done = 0;
        $skipped = 0;

        // Publishing everything works in batches so the request does not time out.
        $query->select('id')->pluck('id')->chunk(50)->each(function ($ids) use ($data, $importer, $all, &$done, &$skipped) {
            if ($all && $done >= self::BULK_LIMIT) {
                return false;
            }

            DB::transaction(function () use ($ids, $data, $importer, &$done, &$skipped) {
                // Only pending rows, so a second click cannot publish twice.
                $candidates = PartCandidate::whereIn('id', $ids)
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
                        $raw = json_decode($candidate->raw_data, true) ?: [];
                        if ($candidate->source === 'mouser' && config('harvest.digikey.show_on_site') && !empty($raw['DigiKey']['specs'])) {
                            $result = app(\App\Services\HarvestCandidateValidator::class)->inspect($candidate);
                            if (!$result['eligible']) {
                                $skipped++;
                                continue;
                            }
                        }
                        if ($candidate->source === 'mouser' && !config('harvest.mouser_show_on_site')) {
                            $skipped++;
                            continue;
                        }
                        $importer->publishCandidate($candidate);
                        $part = Part::where('part_number', $candidate->part_number)->where('manufacturer', $candidate->manufacturer)->first();
                        if ($part) {
                            DB::afterCommit(function () use ($part) {
                                try {
                                    $discovery = app(\App\Services\AlternateDiscoveryService::class);
                                    if ($discovery->hasDiscoveryEvidence($part)) {
                                        \Illuminate\Support\Facades\Cache::lock('ic-discovery:part:'.$part->id, 180)->get(fn () =>
                                            DB::transaction(fn () => $discovery->discoverFor($part, 2)));
                                    }
                                } catch (Throwable $e) {
                                    report($e);
                                }
                            });
                        }
                    }

                    $candidate->forceFill(['status' => $data['status']])->save();
                    $done++;
                }
            });
        });

        $note = $skipped ? " {$skipped} left in the queue: missing specs, permissions or validation requirements." : '';

        if ($all && $done >= self::BULK_LIMIT) {
            $note .= ' Click again to publish more.';
        }

        Inertia::flash('toast', ['type' => $skipped ? 'warning' : 'success', 'message' => "{$done} {$data['status']}.{$note}"]);

        return back();
    }

    /**
     * Add every suggested value to the chosen parts.
     */
    public function accept(Request $request, CatalogImportService $importer, DatasheetReader $reader): RedirectResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array', 'max:30'], 'ids.*' => ['integer']])['ids'];
        $parts = 0;

        DB::transaction(function () use ($ids, $importer, $reader, &$parts) {
            $candidates = PartCandidate::whereIn('id', $ids)->where('status', 'pending')->lockForUpdate()->get();

            foreach ($candidates as $candidate) {
                $suggestions = $this->suggestions($candidate, $importer, $reader);

                if ($suggestions->isEmpty()) {
                    continue;
                }

                $raw = json_decode($candidate->raw_data, true) ?: [];

                foreach ($suggestions as $s) {
                    $raw['ProductAttributes'][] = ['AttributeName' => $s['name'], 'AttributeValue' => $s['value']];
                }

                $candidate->forceFill(['raw_data' => json_encode($raw)])->save();
                $parts++;
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => "Suggested specs added to {$parts} part(s)."]);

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

        // A bulk run shows its own progress instead of a message per part.
        if (! $request->boolean('quiet')) {
            Inertia::flash('toast', ['type' => 'success', 'message' => "CA had specs for {$found} of ".count($ids).'.']);
        }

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
    /** The review queue, optionally narrowed by part number or maker. */
    private function pending(string $search): Builder
    {
        return PartCandidate::where('status', 'pending')
            ->when($search !== '', fn (Builder $query) => $query->where(
                fn (Builder $match) => $match
                    ->where('part_number', 'like', "%{$search}%")
                    ->orWhere('manufacturer', 'like', "%{$search}%")
            ))
            ->oldest('id');
    }

    /** Values from sibling parts, the datasheet and the description, not yet in the specs. */
    private function suggestions(PartCandidate $candidate, CatalogImportService $importer, DatasheetReader $reader): Collection
    {
        $raw = json_decode($candidate->raw_data, true) ?: [];
        $have = $importer->candidateSpecs($candidate);

        return collect($importer->siblingSpecs($candidate))
            ->concat($raw['DatasheetSuggestions'] ?? [])
            ->concat($reader->suggest((string) $candidate->description))
            ->unique('name')
            ->reject(fn (array $s) => array_key_exists($s['name'], $have))
            ->values();
    }
}
