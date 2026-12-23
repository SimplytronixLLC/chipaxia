<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Part;
use App\Models\StockOffer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StockOfferController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->string('search'));

        $offers = StockOffer::with('part:id,part_number,manufacturer')
            ->when($search !== '', function ($query) use ($search) {
                $query->where('lot_code', 'like', "%{$search}%")
                    ->orWhere('supplier_code', 'like', "%{$search}%")
                    ->orWhereHas('part', function ($partQuery) use ($search) {
                        $partQuery->where('part_number', 'like', "%{$search}%")
                            ->orWhere('manufacturer', 'like', "%{$search}%");
                    });
            })
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('Admin/Surplus/Index', [
            'offers' => $offers,
            'parts' => Part::orderBy('part_number')->get(['id', 'part_number', 'manufacturer']),
            'filters' => ['search' => $search],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'part_id' => ['required', 'exists:parts,id'],
            'lot_code' => ['required', 'string', 'max:100'],
            'supplier_code' => ['required', 'string', 'max:100'],
            'quantity' => ['required', 'integer', 'min:1'],
            'unit_price' => ['required', 'numeric', 'min:0'],
            'date_code' => ['nullable', 'string', 'max:50'],
        ]);

        StockOffer::create($validated);

        return back()->with('success', 'Surplus lot added.');
    }

    public function update(Request $request, StockOffer $stockOffer): RedirectResponse
    {
        $validated = $request->validate([
            'part_id' => ['required', 'exists:parts,id'],
            'lot_code' => ['required', 'string', 'max:100'],
            'supplier_code' => ['required', 'string', 'max:100'],
            'quantity' => ['required', 'integer', 'min:1'],
            'unit_price' => ['required', 'numeric', 'min:0'],
            'date_code' => ['nullable', 'string', 'max:50'],
        ]);

        $stockOffer->update($validated);

        return back()->with('success', 'Surplus lot updated.');
    }

    public function destroy(StockOffer $stockOffer): RedirectResponse
    {
        $stockOffer->delete();

        return back()->with('success', 'Surplus lot removed.');
    }
}