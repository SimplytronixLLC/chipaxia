<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Part;
use App\Models\StockOffer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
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
        StockOffer::create($this->validated($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Surplus lot added.']);

        return back();
    }

    public function update(Request $request, StockOffer $stockOffer): RedirectResponse
    {
        $stockOffer->update($this->validated($request, $stockOffer));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Surplus lot updated.']);

        return back();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?StockOffer $offer = null): array
    {
        $data = $request->validate([
            'part_id' => ['required', 'exists:parts,id'],
            'lot_code' => ['required', 'string', 'max:100', Rule::unique('stock_offers')->ignore($offer)],
            'supplier_code' => ['required', 'string', 'max:100'],
            'source_type' => ['required', Rule::in([...StockOffer::SOURCE_TYPES, 'unclassified'])],
            'quantity' => ['required', 'integer', 'min:1'],
            'unit_price' => ['required', 'numeric', 'min:0'],
            'date_code' => ['nullable', 'string', 'max:50'],
            'is_verified' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (array_key_exists('is_verified', $data)) {
            $verified = (bool) $data['is_verified'];
            $level = $offer?->verification_level;
            $data['verification_level'] = $verified
                ? ($level && $level !== 'unverified' ? $level : 'screened')
                : 'unverified';
        }

        return $data;
    }

    public function destroy(StockOffer $stockOffer): RedirectResponse
    {
        $stockOffer->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Surplus lot removed.']);

        return back();
    }
}