<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\VendorStockFile;
use App\Support\Notify;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class StockSubmissionController extends Controller
{
    private const MAX_ROWS = 500;

    private const RULES = [
        'part_number' => ['required', 'string', 'max:120'],
        'manufacturer' => ['required', 'string', 'max:120'],
        'quantity' => ['required', 'integer', 'min:1', 'max:10000000'],
        'unit_price' => ['nullable', 'numeric', 'min:0', 'max:999999'],
        'date_code' => ['nullable', 'string', 'max:50'],
    ];

    public function index(Request $request): Response
    {
        $this->authorizeUpload($request);

        return Inertia::render('Stock/Index', [
            'submissions' => $request->user()->stockSubmissions()->latest('id')->take(100)->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->authorizeUpload($request);

        $this->save($user, [$request->validate(self::RULES)]);

        return back();
    }

    public function import(Request $request): RedirectResponse
    {
        $user = $this->authorizeUpload($request);

        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt,xlsx', 'extensions:csv,txt,xlsx', 'max:2048']]);
        try {
            $input = (new VendorStockFile)->read(
                $request->file('file')->getRealPath(),
                strtolower($request->file('file')->getClientOriginalExtension())
            );
        } catch (\Exception $e) {
            throw ValidationException::withMessages(['file' => 'Unable to import: '.$e->getMessage()]);
        }
        $rows = [];
        $seen = [];
        $fingerprints = [];
        $merged = 0;
        $identical = 0;
        $processed = 0;

        foreach ($input as [$line, $row]) {
            $processed++;

            if ($processed > self::MAX_ROWS) {
                throw ValidationException::withMessages([
                    'file' => 'Upload at most '.self::MAX_ROWS.' rows at a time.',
                ]);
            }

            $row['unit_price'] = trim($row['unit_price'] ?? '') === ''
                ? null
                : trim($row['unit_price']);

            if (
                $row['unit_price'] !== null
                && isset($row['currency'])
                && strtoupper(trim($row['currency'])) !== 'USD'
            ) {
                throw ValidationException::withMessages([
                    'file' => "Row {$line}: USD pricing required.",
                ]);
            }

            $validator = Validator::make($row, self::RULES);

            if ($validator->fails()) {
                throw ValidationException::withMessages([
                    'file' => "Row {$line}: {$validator->errors()->first()} Nothing was uploaded.",
                ]);
            }

            $validated = $validator->validated();

            $validated['part_number'] = strtoupper(trim($validated['part_number']));
            $validated['manufacturer'] = trim($validated['manufacturer']);
            $validated['date_code'] = ($validated['date_code'] ?? '') === '' ? null : $validated['date_code'];
            $validated['quantity'] = (int) $validated['quantity'];
            $validated['unit_price'] = $validated['unit_price'] ?? null;

            $key = json_encode([
                mb_strtolower($validated['part_number']),
                mb_strtolower($validated['manufacturer']),
                $validated['date_code'] ?? '',
            ], JSON_THROW_ON_ERROR);

            $price = $validated['unit_price'] === null
                ? null
                : (float) $validated['unit_price'];

            $key = json_encode([
                $key,
                $price,
            ], JSON_THROW_ON_ERROR);

            $fingerprint = json_encode([
                $key,
                $validated['quantity'],
            ], JSON_THROW_ON_ERROR);

            if (isset($fingerprints[$fingerprint])) {
                $identical++;

                continue;
            }

            $fingerprints[$fingerprint] = true;

            if (isset($seen[$key])) {
                $index = $seen[$key]['index'];
                $quantity = $rows[$index]['quantity']
                    + $validated['quantity'];

                if ($quantity > 10000000) {
                    throw ValidationException::withMessages([
                        'file' => "Row {$line}: consolidated quantity exceeds the allowed limit.",
                    ]);
                }

                $rows[$index]['quantity'] = $quantity;
                $merged++;

                continue;
            }

            $seen[$key] = [
                'index' => count($rows),
                'line' => $line,
            ];

            $rows[] = $validated;
        }

        if ($rows === []) {
            throw ValidationException::withMessages(['file' => 'The file has no rows.']);
        }

        $this->save($user, $rows);

        $count = count($rows);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "{$processed} source rows processed. {$count} lines sent for review. {$merged} rows consolidated. {$identical} identical mapped rows skipped; verify quantities before approval.",
        ]);

        return back();
    }

    private function authorizeUpload(Request $request): User
    {
        abort_unless($request->user()->canUploadStock(), 403);

        return $request->user();
    }

    /** @param  array<int, array<string, mixed>>  $rows */
    private function save(User $user, array $rows): void
    {
        DB::transaction(function () use ($user, $rows) {
            foreach ($rows as $row) {
                $row['unit_price'] = $row['unit_price'] ?? null;
                $row['part_number'] = strtoupper(trim($row['part_number']));
                $user->stockSubmissions()->create($row);
            }
        });

        $count = count($rows);

        Notify::send(
            config('chipaxia.info_email'),
            "Stock to review: {$count} line(s) from {$user->company}",
            'Review: '.url('/admin/submissions'),
            $user->email,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$count} line(s) sent for review."]);
    }
}
