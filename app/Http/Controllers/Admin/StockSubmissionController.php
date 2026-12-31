<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Part;
use App\Models\StockOffer;
use App\Models\StockSubmission;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class StockSubmissionController extends Controller
{
    public function index(Request $request): Response
    {
        $vendor = $request->validate(['vendor' => ['nullable', 'integer', 'min:1']])['vendor'] ?? null;
        $pending = StockSubmission::query()->where('status', 'pending');
        $query = (clone $pending)->when($vendor, fn ($q) => $q->where('user_id', $vendor));

        return Inertia::render('Admin/Submissions/Index', [
            'submissions' => (clone $query)->with('user:id,name,company,email')->oldest('id')->paginate(30)->withQueryString(),
            'selectionIds' => (clone $query)->oldest('id')->limit(500)->pluck('id'),
            'vendors' => User::query()->whereIn('id', $pending->select('user_id'))->orderBy('company')->get(['id', 'name', 'company']),
            'vendor' => $vendor,
        ]);
    }

    public function update(Request $request, StockSubmission $submission): RedirectResponse
    {
        $decision = $request->validate(['status' => ['required', Rule::in(['approved', 'rejected'])]])['status'];

        abort_unless($this->decide($submission->id, $decision), 409);

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$submission->part_number} {$decision}."]);

        return back();
    }

    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['approved', 'rejected'])],
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ]);

        $done = $skipped = $failed = 0;
        foreach ($data['ids'] as $id) {
            try {
                if ($this->decide((int) $id, $data['status'])) {
                    $done++;
                } else {
                    $skipped++;
                }
            } catch (\Exception $exception) {
                report($exception);
                $failed++;
            }
        }

        Log::info('Admin stock submission bulk decision', [
            'admin_id' => $request->user()->id, 'status' => $data['status'],
            'ids' => $data['ids'], 'processed' => $done, 'skipped' => $skipped, 'failed' => $failed,
        ]);
        Inertia::flash('toast', ['type' => $failed ? 'error' : 'success',
            'message' => "{$done} {$data['status']}; {$skipped} skipped; {$failed} failed."]);

        return back();
    }

    private function decide(int $id, string $decision): bool
    {
        return DB::transaction(function () use ($id, $decision) {
            $submission = StockSubmission::lockForUpdate()->find($id);
            if (! $submission || $submission->status !== 'pending') {
                return false;
            }
            if ($decision === 'approved' && $submission->unit_price !== null) {
                $this->publish($submission);
            }
            $submission->forceFill(['status' => $decision])->save();

            return true;
        }, 3);
    }

    private function publish(StockSubmission $submission): void
    {
        $part = Part::firstOrCreate(
            ['part_number' => $submission->part_number, 'manufacturer' => $submission->manufacturer],
            ['category' => 'Uncategorized', 'description' => '', 'lifecycle_status' => 'active'],
        );

        $user = $submission->user;

        if (! $user->supplier_code) {
            // Anonymous code shown publicly instead of the company name.
            $user->forceFill(['supplier_code' => 'SRC-'.Str::upper(Str::random(6))])->save();
        }

        // Listed, but unverified until someone screens it.
        StockOffer::create([
            'part_id' => $part->id,
            'lot_code' => 'SUB-'.str_pad((string) $submission->id, 6, '0', STR_PAD_LEFT),
            'supplier_code' => $user->supplier_code,
            'source_type' => 'unclassified',
            'quantity' => $submission->quantity,
            'unit_price' => $submission->unit_price,
            'date_code' => $submission->date_code,
            'is_active' => true,
        ]);
    }
}
