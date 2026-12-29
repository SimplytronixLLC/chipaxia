<?php
namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;

class VendorNetworkController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $approved = $user->canUploadStock();
        $requirements = $approved ? DB::table('vendor_invitations as v')
            ->join('sourcing_requests as r','r.id','=','v.sourcing_request_id')
            ->where('v.user_id',$user->id)->where('v.status','open')
            ->whereIn('r.status',['open','sourcing','quoted'])
            ->select('v.id','r.part_number','r.manufacturer','r.quantity')
            ->orderByDesc('v.id')->paginate(25) : null;
        $offers = $approved ? DB::table('vendor_responses as o')
            ->join('vendor_invitations as v','v.id','=','o.vendor_invitation_id')
            ->join('sourcing_requests as r','r.id','=','v.sourcing_request_id')
            ->where('v.user_id',$user->id)
            ->select('o.id','o.available_quantity','o.cost','o.date_code','o.lead_time','o.status','r.part_number')
            ->orderByDesc('o.id')->limit(100)->get() : [];
        return Inertia::render('Vendor/Index', ['approved'=>$approved,'requirements'=>$requirements,'offers'=>$offers]);
    }

    public function respond(Request $request, int $invitation)
    {
        abort_unless($request->user()->canUploadStock(),403);
        $data = $request->validate([
            'available_quantity'=>'required|integer|min:1|max:1000000',
            'cost'=>'required|decimal:0,4|min:0.0001|max:999999',
            'date_code'=>'required|string|max:80',
            'lead_time'=>'required|string|max:100',
            'part_condition'=>'required|in:Original New,NOS,Original New - Open Packaging,Refurbished,Used/Pulled,Other',
            'packaging'=>'nullable|string|max:100',
        ]);
        DB::transaction(function () use ($request,$invitation,$data) {
            $v = DB::table('vendor_invitations')->where('id',$invitation)
                ->where('user_id',$request->user()->id)->lockForUpdate()->first();
            abort_unless($v,404);
            abort_unless($v->status==='open',409);
            $rfq = DB::table('sourcing_requests')->where('id',$v->sourcing_request_id)->lockForUpdate()->first();
            abort_unless($rfq && in_array($rfq->status,['open','sourcing','quoted'],true),409);
            DB::table('vendor_responses')->insert($data+[
                'vendor_invitation_id'=>$v->id,'external_key'=>(string) Str::uuid(),
                'status'=>'submitted','created_at'=>now(),'updated_at'=>now(),
            ]);
            DB::table('vendor_invitations')->where('id',$v->id)->update(['status'=>'responded','updated_at'=>now()]);
        });
        return back();
    }

    public function adminIndex()
    {
        return Inertia::render('Vendor/Admin',[
            'vendors'=>User::query()->where('account_status','approved')->whereIn('account_type',['stockist','distributor'])->select('id','company','name')->orderBy('company')->limit(500)->get(),
            'rfqs'=>DB::table('sourcing_requests')->whereIn('status',['open','sourcing','quoted'])->select('id','reference','part_number','manufacturer','quantity')->orderByDesc('id')->limit(100)->get(),
            'offers'=>DB::table('vendor_responses as o')->join('vendor_invitations as v','v.id','=','o.vendor_invitation_id')->join('users as u','u.id','=','v.user_id')->join('sourcing_requests as r','r.id','=','v.sourcing_request_id')->select('o.*','u.company','r.part_number','r.reference')->orderByDesc('o.id')->limit(100)->get(),
        ]);
    }

    public function invite(Request $request)
    {
        $data=$request->validate(['rfq_id'=>'required|integer|exists:sourcing_requests,id','vendor_ids'=>'required|array|min:1|max:100','vendor_ids.*'=>'required|integer|distinct|exists:users,id']);
        DB::transaction(function () use ($data,$request) {
            $rfq=DB::table('sourcing_requests')->where('id',$data['rfq_id'])->lockForUpdate()->first();
            abort_unless($rfq && in_array($rfq->status,['open','sourcing','quoted'],true),409);
            foreach ($data['vendor_ids'] as $id) {
                $vendor=User::findOrFail($id);
                abort_unless($vendor->canUploadStock(),422);
                DB::table('vendor_invitations')->insertOrIgnore(['user_id'=>$id,'sourcing_request_id'=>$rfq->id,'created_by'=>$request->user()->id,'status'=>'open','created_at'=>now(),'updated_at'=>now()]);
            }
        });
        return back();
    }
}
