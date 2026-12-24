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
        'unit_price' => ['required', 'numeric', 'min:0', 'max:999999'],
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

        $rows = [];
        $line = 1;

        while (($values = fgetcsv($handle, escape: '')) !== false) {
            $line++;

            if ($values === [null]) {
                continue;
            }

            $row = array_combine($headers, array_slice(array_pad($values, count($headers), null), 0, count($headers)));
            $validator = Validator::make($row, self::RULES);

            if ($validator->fails()) {
                throw ValidationException::withMessages(['file' => "Row {$line}: {$validator->errors()->first()} Nothing was uploaded."]);
            }

            $rows[] = $validator->validated();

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
