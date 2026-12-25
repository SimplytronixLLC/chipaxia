<?php

namespace App\Http\Controllers;

use App\Models\Part;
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
            // A part number needs at least one letter or digit.
            'mpn' => ['required', 'string', 'max:120', 'regex:/[A-Za-z0-9]/'],
            'manufacturer' => ['nullable', 'string', 'max:120'],
        ], [
            'mpn.regex' => 'Enter a part number with letters or digits.',
        ]);

        $mpn = strtoupper(trim($validated['mpn']));
        $manufacturer = trim((string) ($validated['manufacturer'] ?? '')) ?: null;

        // Parts we already list go straight to their catalog page.
        $listed = Part::where('part_number', $mpn)
            ->when($manufacturer, fn ($query) => $query->where('manufacturer', $manufacturer))
            ->limit(2)
            ->pluck('id');

        if ($listed->count() === 1) {
            return redirect()->route('catalog.show', ['part' => $listed->first()]);
        }

        if ($listed->count() > 1) {
            return redirect()->route('catalog.index', ['q' => $mpn]);
        }

        // Anything else is recorded, so demand for unlisted parts can be seen.
        $part = PartEnrichment::where('mpn', $mpn)->where('manufacturer', $manufacturer)->first()
            ?? PartEnrichment::create([
                'mpn' => $mpn,
                'manufacturer' => $manufacturer,
                'slug' => $this->slugFor($mpn, $manufacturer),
                'status' => 'pending',
                'search_hits' => 0,
            ]);

        $part->increment('search_hits');
        $part->forceFill(['last_requested_at' => now()])->save();

        return redirect()->route('parts.show', ['slug' => $part->slug]);
    }

    /** Different part numbers can read the same as a slug, such as MAX232 and MAX232+. */
    private function slugFor(string $mpn, ?string $manufacturer): string
    {
        $slug = Str::limit(Str::slug($manufacturer ? "{$manufacturer}-{$mpn}" : $mpn), 160, '') ?: 'part';

        return PartEnrichment::where('slug', $slug)->exists()
            ? $slug.'-'.substr(md5($manufacturer.'|'.$mpn), 0, 8)
            : $slug;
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
                'lifecycle_status' => $part->lifecycle_status,
                'pcn_eol_notes' => $part->pcn_eol_notes,
                'engineering_summary' => $part->engineering_summary,
                'pin_to_pin_replacements' => $part->pin_to_pin_replacements ?? [],
                'key_specs' => $part->key_specs ?? [],
                'has_oem_excess' => $part->has_oem_excess,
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