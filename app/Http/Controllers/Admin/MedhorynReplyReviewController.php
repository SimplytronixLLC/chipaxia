<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Medhoryn\ReplyReviewDecision;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class MedhorynReplyReviewController extends Controller
{
    public function index(): JsonResponse
    {
        abort_unless(config('medhoryn.enabled'), 403);
        return response()->json(DB::table('medhoryn_reply_reviews as r')
            ->join('medhoryn_contacts as c', 'c.id', '=', 'r.contact_id')
            ->where('r.status', 'pending')
            ->select('r.id', 'r.contact_id', 'r.intent', 'r.occurred_at', 'r.evidence_excerpt', 'c.email', 'c.status as contact_status')
            ->orderByRaw("CASE WHEN r.intent = 'suppression_review' THEN 0 ELSE 1 END")
            ->orderBy('r.id')->paginate(50))->header('Cache-Control', 'private, no-store');
    }

    public function decide(Request $request, int $id, ReplyReviewDecision $service): JsonResponse
    {
        abort_unless(config('medhoryn.enabled'), 403);
        $data = $request->validate(['decision' => ['required', 'in:dismiss,unsubscribe,genuine_reply,confirmed_rfq,hard_bounce,confirmed_departure']]);
        $actor = $request->user();
        abort_if($actor === null, 403);
        try {
            $service->decide($id, (int) $actor->getAuthIdentifier(), $data['decision']);
        } catch (RuntimeException) {
            abort(409, 'Review unavailable or already decided.');
        }
        return response()->json(['reviewed' => $id]);
    }
}
