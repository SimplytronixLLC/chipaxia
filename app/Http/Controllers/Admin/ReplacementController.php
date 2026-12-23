<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Part;
use App\Models\Replacement;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ReplacementController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->string('search'));

        $replacements = Replacement::query()
            ->when($search !== '', function ($query) use ($search) {
                $query->where('summary', 'like', "%{$search}%")
                    ->orWhere('compatibility', 'like', "%{$search}%")
                    ->orWhere('confidence', 'like', "%{$search}%");
            })
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('Admin/Replacements/Index', [
            'replacements' => $replacements,
            'parts' => Part::orderBy('part_number')->get(['id', 'part_number', 'manufacturer']),
            'filters' => ['search' => $search],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'original_part_id' => ['required', 'exists:parts,id'],
            'replacement_part_id' => [
                'required', 'exists:parts,id', 'different:original_part_id',
                Rule::unique('replacements')->where('original_part_id', $request->input('original_part_id')),
            ],
            'compatibility' => ['nullable', 'string', 'max:100'],
            'confidence' => ['nullable', 'string', 'max:100'],
            'summary' => ['nullable', 'string', 'max:255'],
            'technical_notes' => ['nullable', 'string'],
            'verified_by' => ['nullable', 'string', 'max:120'],
        ]);

        // These columns are NOT NULL in the database.
        $validated['compatibility'] ??= 'form_fit_function';
        $validated['confidence'] ??= 'candidate';
        $validated['summary'] ??= '';
        $validated['verified_at'] = $validated['confidence'] === 'verified' ? now() : null;

        Replacement::create($validated);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Cross-reference added.']);

        return back();
    }

    public function destroy(Replacement $replacement): RedirectResponse
    {
        $replacement->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Cross-reference removed.']);

        return back();
    }
}