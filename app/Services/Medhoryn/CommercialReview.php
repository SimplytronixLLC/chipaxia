<?php
namespace App\Services\Medhoryn;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
final class CommercialReview
{
    public function decide(int $id, int $actor, array $data): array
    {
        abort_unless(config('medhoryn.enabled') && !config('medhoryn.outreach'), 403);
        return DB::transaction(function () use ($id, $actor, $data) {
            $initial = DB::table('medhoryn_outreach_drafts')->where('id', $id)->firstOrFail();
            $contact = DB::table('medhoryn_contacts')->where('id', $initial->contact_id)->lockForUpdate()->firstOrFail();
            $draft = DB::table('medhoryn_outreach_drafts')->where('id', $id)->lockForUpdate()->firstOrFail();
            $action = $data['action'];
            if (!in_array($action, ['approve','hold','reject'], true) || !in_array($draft->status, ['pending_review','held','approved'], true)) {
                throw ValidationException::withMessages(['action'=>'Draft is no longer reviewable.']);
            }
            if ($action === 'approve' && ($contact->suppressed_at !== null || !in_array($contact->status, ['active','domain_validated'], true)
                || !filter_var($contact->email, FILTER_VALIDATE_EMAIL) || str_starts_with($contact->email, '*')
                || DB::table('medhoryn_contact_evidence')->where('contact_id',$contact->id)->whereIn('kind',['unsubscribe','hard_bounce','confirmed_departure'])->exists()
                || DB::table('medhoryn_reply_reviews')->where('contact_id',$contact->id)->where('intent','suppression_review')->whereIn('status',['pending','unsubscribe'])->exists())) {
                throw ValidationException::withMessages(['action'=>'Contact is not eligible for approval.']);
            }
            $status = ['approve'=>'approved','hold'=>'held','reject'=>'rejected'][$action];
            if ($draft->status === $status) return ['status'=>$status,'changed'=>false,'outreach'=>false];
            $due = $action === 'approve' ? now()->addDays((int) $data['delay_days']) : null;
            DB::table('medhoryn_outreach_drafts')->where('id',$id)->update(['status'=>$status,'review_due_at'=>$due,'updated_at'=>now()]);
            DB::table('medhoryn_audit_events')->insert(['user_id'=>$actor,'event'=>'commercial_draft_reviewed','metadata'=>json_encode(['draft_id'=>$id,'from'=>$draft->status,'to'=>$status,'reason'=>$data['reason']],JSON_THROW_ON_ERROR),'created_at'=>now(),'updated_at'=>now()]);
            return ['status'=>$status,'changed'=>true,'outreach'=>false];
        });
    }
}
