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

    public function correct(Request $request, int $id, \App\Services\Medhoryn\HistoricalCatalogueMatcher $matcher): JsonResponse
    {
        abort_unless(config('medhoryn.enabled'), 403);
        $data = $request->validate([
            'part_number' => ['required', 'string', 'max:120'],
            'manufacturer' => ['nullable', 'string', 'max:120'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:9999999999'],
            'quoted_price_usd' => ['nullable', 'numeric', 'min:0', 'max:999999999999', 'decimal:0,6'],
            'reason' => ['required', 'string', 'max:500'],
        ]);
        $reviewer = $request->user();
        abort_if($reviewer === null, 403);
        DB::transaction(function () use ($id, $data, $reviewer, $matcher) {
            $row = DB::table('medhoryn_attachment_rows')->where('id', $id)->lockForUpdate()->firstOrFail();
            abort_unless($row->status === 'review_required', 409);
            $fields = array_intersect_key($data, array_flip(['part_number', 'manufacturer', 'quantity', 'quoted_price_usd']));
            $match = $matcher->match($data['part_number'], $data['manufacturer'] ?? $row->manufacturer);
            DB::table('medhoryn_attachment_rows')->where('id', $id)->update($fields + [
                'candidate_part_id' => $match['part_id'],
                'catalogue_match_status' => $match['status'],
                'updated_at' => now(),
            ]);
            DB::table('medhoryn_audit_events')->insert([
                'user_id' => $reviewer->getAuthIdentifier(),
                'event' => 'historical_requirement_corrected',
                'metadata' => json_encode(['row_id' => $id, 'before' => array_intersect_key((array) $row, $fields), 'after' => $fields, 'reason' => $data['reason']], JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
        return response()->json(['corrected' => $id]);
    }

    public function source(int $id): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        abort_unless(config('medhoryn.enabled'), 403);
        $attachment = DB::table('medhoryn_attachment_inventory')->where('id', $id)->firstOrFail();
        $path = (string) $attachment->storage_path;
        abort_unless(preg_match('#^medhoryn/attachments/[a-f0-9]{64}$#D', $path) === 1, 404);
        $disk = \Illuminate\Support\Facades\Storage::disk('local');
        abort_unless($disk->exists($path), 404);
        abort_unless($disk->size($path) === (int) $attachment->bytes, 409);
        $digest = hash_file('sha256', $disk->path($path));
        abort_unless(is_string($attachment->content_sha256) && is_string($digest) && hash_equals($attachment->content_sha256, $digest), 409);
        $extension = strtolower(pathinfo((string) $attachment->filename, PATHINFO_EXTENSION));
        abort_unless(in_array($extension, ['pdf', 'csv', 'xls', 'xlsx'], true), 404);
        return $disk->download($path, 'historical-attachment-'.$id.'.'.$extension, [
            'Content-Type' => 'application/octet-stream',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
