<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Medhoryn\HistoricalRequirementReview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class MedhorynRequirementReviewController extends Controller
{
    public function index(): JsonResponse
    {
        abort_unless(config('medhoryn.enabled'), 403);
        return response()->json(DB::table('medhoryn_attachment_rows as r')
            ->join('medhoryn_attachment_inventory as a', 'a.id', '=', 'r.attachment_id')
            ->where('r.status', 'review_required')
            ->select('r.id', 'r.part_number', 'r.manufacturer', 'r.quantity', 'r.quoted_price_usd', 'r.target_price_usd', 'r.requirement_date', 'r.catalogue_match_status', 'r.source_line', 'a.id as attachment_id', 'a.contact_id')
            ->orderBy('r.id')->paginate(50))->header('Cache-Control', 'private, no-store');
    }

    public function decide(Request $request, HistoricalRequirementReview $review): JsonResponse
    {
        abort_unless(config('medhoryn.enabled'), 403);
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:50'],
            'ids.*' => ['required', 'integer', 'min:1', 'distinct', 'exists:medhoryn_attachment_rows,id'],
            'decision' => ['required', 'in:approve,reject'],
        ]);
        $reviewer = $request->user();
        abort_if($reviewer === null, 403);
        $completed = [];
        $failed = [];
        foreach ($data['ids'] as $id) {
            try {
                $review->decide((int) $id, (int) $reviewer->getAuthIdentifier(), $data['decision'] === 'approve');
                $completed[] = (int) $id;
            } catch (RuntimeException) {
                $failed[] = (int) $id;
            }
        }
        return response()->json(['completed' => $completed, 'failed' => $failed]);
    }
}
