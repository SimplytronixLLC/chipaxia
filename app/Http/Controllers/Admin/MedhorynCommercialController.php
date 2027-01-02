<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Services\Medhoryn\CommercialReview;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class MedhorynCommercialController extends Controller {
    public function index(Request $request) {
        abort_unless(config('medhoryn.enabled') && !config('medhoryn.outreach'),403);
        $data=$request->validate(['status'=>'nullable|in:pending_review,approved,held,rejected,blocked']);
        return response()->json(DB::table('medhoryn_outreach_drafts as d')->join('medhoryn_contacts as c','c.id','=','d.contact_id')->leftJoin('medhoryn_intelligence_profiles as p','p.contact_id','=','c.id')->where('d.status',$data['status']??'pending_review')->select('d.id','d.subject','d.body','d.status','d.review_due_at','c.email','c.status as contact_status','p.history_score')->orderByDesc('p.history_score')->orderBy('d.id')->paginate(25))->header('Cache-Control','private, no-store');
    }
    public function decide(Request $request,int $id,CommercialReview $review) {
        $data=$request->validate(['action'=>'required|in:approve,hold,reject','reason'=>'required|string|max:500','delay_days'=>'required|integer|min:1|max:90']);
        return response()->json($review->decide($id,(int)$request->user()->getAuthIdentifier(),$data));
    }
}
