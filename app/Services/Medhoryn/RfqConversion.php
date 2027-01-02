<?php
namespace App\Services\Medhoryn;
use App\Models\SourcingRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use RuntimeException;
final class RfqConversion {
 // Internal service only: caller must authenticate and authorize administrator.
 public function approve(int $id, int $actor, array $details): array {
  if (!config('medhoryn.enabled') || config('medhoryn.outreach')) throw new RuntimeException('Unsafe engine configuration.');
  $data=Validator::make($details,['contact_name'=>'required|string|max:255','company'=>'required|string|max:255','manufacturer'=>'nullable|string|max:255','target_price'=>'nullable|numeric|min:0|max:999999.9999','quantity'=>'required|integer|min:1|max:2147483647','current_requirement_confirmed'=>'accepted'])->validate();
  return DB::transaction(function() use($id,$actor,$data){
   $row=DB::table('medhoryn_rfq_candidates')->where('id',$id)->lockForUpdate()->firstOrFail();
   if($row->sourcing_request_id!==null) return ['id'=>$row->sourcing_request_id,'created'=>false];
   if($row->status!=='pending_review') throw new RuntimeException('Candidate not pending.');
   $contact=DB::table('medhoryn_contacts')->where('id',$row->contact_id)->lockForUpdate()->firstOrFail();
   if($contact->suppressed_at!==null || !in_array($contact->status,['active','domain_validated'],true) || DB::table('medhoryn_contact_evidence')->where('contact_id',$contact->id)->where('kind','unsubscribe')->exists() || DB::table('medhoryn_reply_reviews')->where('contact_id',$contact->id)->where('intent','suppression_review')->where('status','pending')->exists()) throw new RuntimeException('Contact blocked.');
   $requestId=DB::table('sourcing_requests')->insertGetId(['reference'=>SourcingRequest::generateReference(),'contact_name'=>$data['contact_name'],'contact_email'=>$contact->email,'company'=>$data['company'],'part_number'=>$row->part_number,'manufacturer'=>$data['manufacturer']??null,'quantity'=>$data['quantity'],'target_price'=>$data['target_price']??null,'status'=>'open','notes'=>'MEDHORYN candidate #'.$id,'created_at'=>now(),'updated_at'=>now()]);
   DB::table('medhoryn_rfq_candidates')->where('id',$id)->update(['sourcing_request_id'=>$requestId,'status'=>'converted','updated_at'=>now()]);
   DB::table('medhoryn_audit_events')->insert(['user_id'=>$actor,'event'=>'rfq_candidate_converted','metadata'=>json_encode(['candidate_id'=>$id,'sourcing_request_id'=>$requestId],JSON_THROW_ON_ERROR),'created_at'=>now(),'updated_at'=>now()]);
   return ['id'=>$requestId,'created'=>true];
  });
 }
}
