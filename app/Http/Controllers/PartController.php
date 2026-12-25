<?php

namespace App\Http\Controllers;

use App\Models\Part;
use App\Models\PartEnrichment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PartController extends Controller
{
    /** The homepage search: show what we list, otherwise take a sourcing request. */
    public function search(Request $request): RedirectResponse
    {
        $validated = $request->validate(
            ['mpn' => ['required', 'string', 'max:120', 'regex:/[A-Za-z0-9]/']],
            ['mpn.regex' => 'Enter a part number with letters or digits.'],
        );

        return $this->find(trim($validated['mpn']));
    }

    /** Links to the old lookup pages still lead somewhere useful. */
    public function show(string $slug): RedirectResponse
    {
        return $this->find(PartEnrichment::where('slug', $slug)->firstOrFail()->mpn);
    }

    private function find(string $mpn): RedirectResponse
    {
        $upper = mb_strtoupper($mpn);

        // Exact matches only, so MAX232+ is never answered with MAX232.
        $ids = Part::whereIn('part_number', array_unique([$upper, $mpn]))->limit(2)->pluck('id');

        if ($ids->count() === 1) {
            return redirect()->route('catalog.show', ['part' => $ids->first()]);
        }

        // Several makers share the number, or there are longer numbers that start with it.
        if ($ids->count() > 1 || Part::where('part_number', 'like', $upper.'%')->exists()) {
            return redirect()->route('catalog.index', ['q' => $upper]);
        }

        return redirect()->route('rfq.create', ['part' => $upper]);
    }
}
