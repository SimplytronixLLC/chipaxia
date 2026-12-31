<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\CatalogImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class ImportController extends Controller
{
    public function store(Request $request, CatalogImportService $importer): RedirectResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'string', 'in:parts,surplus,replacements'],
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:51200'],
        ]);

        $storedPath = $validated['file']->store('imports', 'local');
        $fullPath = Storage::disk('local')->path($storedPath);

        try {
            $summary = $importer->importCsv($validated['type'], $fullPath);
        } finally {
            Storage::disk('local')->delete($storedPath);
        }

        $message = sprintf(
            'Import finished: %d processed, %d skipped.',
            $summary['imported'],
            $summary['skipped']
        );

        if ($summary['errors'] !== []) {
            $message .= ' First problem: '.$summary['errors'][0];
        }

        Inertia::flash('toast', ['type' => $summary['skipped'] ? 'warning' : 'success', 'message' => $message]);

        return back();
    }
}
