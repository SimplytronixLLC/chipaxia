<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Services\Medhoryn\RfqConversion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;
final class MedhorynRfqController extends Controller {
 public function index() {
  abort_unless(config('medhoryn.enabled'),403);
  return response()->json(DB::table('medhoryn_rfq_candidates as r')->join('medhoryn_contacts as c','c.id','=','r.contact_id')->where('r.status','pending_review')->select('r.id','r.part_number','r.quantity','c.email','c.status as contact_status')->orderBy('r.id')->paginate(25))->header('Cache-Control','private, no-store');
 }
 public function approve(Request $request,int $id,RfqConversion $service) {
  abort_unless(config('medhoryn.enabled') && !config('medhoryn.outreach'),403);
  try { return response()->json($service->approve($id,(int)$request->user()->getAuthIdentifier(),$request->all())); }
  catch (RuntimeException $e) { abort(409,'Candidate unavailable or contact blocked.'); }
 }
 public function reject(Request $request,int $id) {
  abort_unless(config('medhoryn.enabled') && !config('medhoryn.outreach'),403);
  $data=$request->validate(['reason'=>'required|string|max:500']);
  DB::transaction(function() use($request,$id,$data){
   $row=DB::table('medhoryn_rfq_candidates')->where('id',$id)->lockForUpdate()->firstOrFail();
   abort_unless($row->status==='pending_review' && $row->sourcing_request_id===null,409);
   DB::table('medhoryn_rfq_candidates')->where('id',$id)->update(['status'=>'rejected','updated_at'=>now()]);
   DB::table('medhoryn_audit_events')->insert(['user_id'=>$request->user()->getAuthIdentifier(),'event'=>'rfq_candidate_rejected','metadata'=>json_encode(['candidate_id'=>$id,'reason'=>$data['reason']],JSON_THROW_ON_ERROR),'created_at'=>now(),'updated_at'=>now()]);
  });
  return response()->json(['rejected'=>$id]);
 }
}
