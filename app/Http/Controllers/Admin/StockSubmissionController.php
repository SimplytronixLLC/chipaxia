<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Part;
use App\Models\StockOffer;
use App\Models\StockSubmission;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class StockSubmissionController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Admin/Submissions/Index', [
            'submissions' => StockSubmission::with('user:id,name,company,email')
                ->where('status', 'pending')
                ->oldest('id')
                ->paginate(30),
        ]);
    }

    public function update(Request $request, StockSubmission $submission): RedirectResponse
    {
        $decision = $request->validate(['status' => ['required', Rule::in(['approved', 'rejected'])]])['status'];

        DB::transaction(function () use ($submission, $decision) {
            $submission = StockSubmission::lockForUpdate()->findOrFail($submission->id);

            // A second click must not publish the same lot twice.
            abort_unless($submission->status === 'pending', 409);

            if ($decision === 'approved' && $submission->unit_price !== null) {
                $this->publish($submission);
            }

            $submission->forceFill(['status' => $decision])->save();
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$submission->part_number} {$decision}."]);

        return back();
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
