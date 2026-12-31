<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Medhoryn\ContactNormalizer;
use App\Services\Medhoryn\RequirementHeaderMapper;
use App\Services\Medhoryn\SpreadsheetReader;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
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
        if (!$headers) {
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
}
