<?php

namespace App\Http\Controllers;

use App\Models\User;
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

        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:2048']]);

        $handle = fopen($request->file('file')->getRealPath(), 'r');
        $headers = array_map(
            fn ($h) => strtolower(trim((string) $h, " \t\n\r\0\x0B\xEF\xBB\xBF")),
            fgetcsv($handle, escape: '') ?: [],
        );

        $aliases = [
            'mpn'=>'part_number','part #'=>'part_number','p/n'=>'part_number','part number'=>'part_number',
            'mfr'=>'manufacturer','mfg'=>'manufacturer','brand'=>'manufacturer',
            'stock'=>'quantity','qty'=>'quantity','available'=>'quantity',
            'cost'=>'unit_price','usd'=>'unit_price','unit price'=>'unit_price',
            'dc'=>'date_code','d/c'=>'date_code','date code'=>'date_code',
        ];
        $headers = array_map(fn ($h) => $aliases[$h] ?? $h, $headers);
        if (!$headers || count($headers) !== count(array_unique($headers))
            || array_diff(['part_number','manufacturer','quantity'], $headers)) {
            fclose($handle);
            throw ValidationException::withMessages(['file'=>'Missing required columns or duplicate mapped headers.']);
        }
        $rows = [];
        $seen = [];
        $line = 1;

        while (($values = fgetcsv($handle, escape: '')) !== false) {
            $line++;

            if ($values === [null]) {
                continue;
            }

            if (count($values) !== count($headers)) {
                fclose($handle);
                throw ValidationException::withMessages(['file'=>"Row {$line}: column count mismatch."]);
            }
            $row = array_combine($headers, $values);
            $row['unit_price'] = trim($row['unit_price'] ?? '') === '' ? null : trim($row['unit_price']);
            if ($row['unit_price'] !== null && isset($row['currency']) && strtoupper(trim($row['currency'])) !== 'USD') {
                fclose($handle);
                throw ValidationException::withMessages(['file'=>"Row {$line}: USD pricing required."]);
            }
            $validator = Validator::make($row, self::RULES);

            if ($validator->fails()) {
                throw ValidationException::withMessages(['file' => "Row {$line}: {$validator->errors()->first()} Nothing was uploaded."]);
            }

            $validated = $validator->validated();
            $key = json_encode([mb_strtolower(trim($validated['part_number'])),mb_strtolower(trim($validated['manufacturer'])),trim($validated['date_code'] ?? '')], JSON_THROW_ON_ERROR);
            if (isset($seen[$key])) {
                fclose($handle);
                throw ValidationException::withMessages(['file'=>"Row {$line}: duplicate part, manufacturer and date code. Consolidate before uploading."]);
            }
            $seen[$key] = true;
            $rows[] = $validated;

            if (count($rows) > self::MAX_ROWS) {
                throw ValidationException::withMessages(['file' => 'Upload at most '.self::MAX_ROWS.' rows at a time.']);
            }
        }

        fclose($handle);

        if ($rows === []) {
            throw ValidationException::withMessages(['file' => 'The file has no rows.']);
        }

        $this->save($user, $rows);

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
