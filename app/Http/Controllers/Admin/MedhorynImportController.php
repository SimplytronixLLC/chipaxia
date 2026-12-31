<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Medhoryn\ContactNormalizer;
use App\Services\Medhoryn\ImportMapping;
use App\Services\Medhoryn\RequirementHeaderMapper;
use App\Services\Medhoryn\SpreadsheetReader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class MedhorynImportController extends Controller
{
    public function preview(Request $request, SpreadsheetReader $reader, ContactNormalizer $contacts, RequirementHeaderMapper $requirements): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xls,xlsx,csv,txt', 'max:51200'],
            'header_row' => ['required', 'integer', 'min:1', 'max:20'],
        ]);
        $file = $request->file('file');
        $start = (int) $request->input('header_row');
        try {
            $result = $reader->read($file->getPathname(), $start, 6);
        } catch (\Exception $e) {
            throw ValidationException::withMessages(['file' => 'Unable to read this spreadsheet. Check format and supported dimensions.']);
        }
        $headers = array_shift($result['rows']);
        if (! $headers) {
            throw ValidationException::withMessages(['file' => 'No header row found.']);
        }

        return response()->json([
            'headers' => $headers,
            'contact_mapping' => $contacts->mapHeaders($headers),
            'requirement_mapping' => $requirements->map($headers),
            'sample' => $result['rows'],
            'total_rows' => max(0, $result['total_rows'] - $start),
        ])->header('Cache-Control', 'no-store');
    }

    public function confirm(Request $request, SpreadsheetReader $reader, ImportMapping $mapper): JsonResponse
    {
        abort_unless(config('medhoryn.enabled'), 503, 'Imports are disabled pending activation.');
        $request->validate([
            'file' => ['required', 'file', 'mimes:xls,xlsx,csv,txt', 'max:51200'],
            'header_row' => ['required', 'integer', 'min:1', 'max:20'],
            'mapping' => ['required', 'array'],
            'authorized' => ['accepted'],
        ]);
        $file = $request->file('file');
        $header = (int) $request->input('header_row');
        try {
            $sample = $reader->read($file->getPathname(), $header, 1);
        } catch (\Exception $e) {
            throw ValidationException::withMessages(['file' => 'Unable to read spreadsheet.']);
        }
        if (empty($sample['rows'][0]) || $sample['total_rows'] <= $header) {
            throw ValidationException::withMessages(['file' => 'No data rows found.']);
        }
        $mapping = $mapper->validate($request->input('mapping'), count($sample['rows'][0]));
        $hash = hash_file('sha256', $file->getPathname());
        $path = $file->store('medhoryn/imports', 'local');
        if (! $path) {
            abort(503, 'Unable to store import.');
        }
        try {
            $id = DB::transaction(function () use ($request, $header, $sample, $mapping, $hash, $path) {
                $id = DB::table('medhoryn_imports')->insertGetId([
                    'user_id' => $request->user()->id, 'status' => 'pending', 'storage_path' => $path,
                    'source_hash' => $hash, 'mapping' => json_encode($mapping, JSON_THROW_ON_ERROR),
                    'next_row' => $header + 1, 'total_rows' => $sample['total_rows'] - $header,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                DB::table('medhoryn_audit_events')->insert([
                    'user_id' => $request->user()->id, 'event' => 'import_authorized',
                    'metadata' => json_encode(['import_id' => $id]), 'created_at' => now(), 'updated_at' => now(),
                ]);

                return $id;
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }

        return response()->json(['id' => $id, 'status' => 'pending'], 202)->header('Cache-Control', 'no-store');
    }
}
