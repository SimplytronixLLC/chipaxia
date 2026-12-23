<?php

namespace App\Http\Controllers;

use App\Jobs\EnrichPartJob;
use App\Models\PartEnrichment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class PartController extends Controller
{
    public function search(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'mpn' => ['required', 'string', 'max:120'],
            'manufacturer' => ['nullable', 'string', 'max:120'],
        ]);

        $mpn = strtoupper(trim($validated['mpn']));
        $manufacturer = isset($validated['manufacturer']) && $validated['manufacturer'] !== ''
            ? trim($validated['manufacturer'])
            : null;

        $slug = Str::slug($manufacturer ? "{$manufacturer}-{$mpn}" : $mpn);

        $part = PartEnrichment::firstOrCreate(
            ['slug' => $slug],
            [
                'mpn' => $mpn,
                'manufacturer' => $manufacturer,
                'status' => 'pending',
                'search_hits' => 0,
            ]
        );

        $part->increment('search_hits');
        $part->forceFill(['last_requested_at' => now()])->save();

        if (in_array($part->status, ['pending', 'failed'], true)) {
            EnrichPartJob::dispatch($part->id);
        }

        return redirect()->route('parts.show', ['slug' => $part->slug]);
    }

    public function show(string $slug): Response
    {
        $part = PartEnrichment::where('slug', $slug)->firstOrFail();

        $robots = $part->robotsMeta();

        return Inertia::render('parts/Show', [
            'part' => [
                'id' => $part->id,
                'mpn' => $part->mpn,
                'manufacturer' => $part->manufacturer,
                'slug' => $part->slug,
                'status' => $part->status,
                'lifecycle_status' => $part->lifecycle_status,
                'pcn_eol_notes' => $part->pcn_eol_notes,
                'engineering_summary' => $part->engineering_summary,
                'pin_to_pin_replacements' => $part->pin_to_pin_replacements ?? [],
                'key_specs' => $part->key_specs ?? [],
                'has_oem_excess' => $part->has_oem_excess,
                'search_hits' => $part->search_hits,
                'enriched_at' => $part->enriched_at?->toIso8601String(),
            ],
            'seo' => [
                'robots' => $robots,
                'is_indexable' => str_starts_with($robots, 'index,'),
                'canonical' => route('parts.show', ['slug' => $part->slug]),
            ],
        ]);
    }
}