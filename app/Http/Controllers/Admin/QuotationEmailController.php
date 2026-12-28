<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

final class QuotationEmailController extends Controller
{
    public function send(Request $request,int $quotation)
    {
        $data=$request->validate([
            'confirmed'=>'required|accepted','recipient'=>'required|email:rfc|max:254',
            'subject'=>'required|string|max:200|not_regex:/[\\r\\n]/',
            'body'=>'required|string|max:12000','pdf_sha256'=>'required|regex:/^[a-f0-9]{64}$/D',
        ]);
        abort_unless(config('erp.quotation_email_enabled',false),503);
        [$id,$bytes,$name]=DB::transaction(function () use ($request,$quotation,$data) {
            $q=DB::table('sales_quotations')->where('id',$quotation)->lockForUpdate()->first();
            abort_unless($q,404);
            abort_unless($q->status==='approved' && $q->erp_validation_status==='validated'
                && $q->external_key && preg_match('/^[a-f0-9-]{36}$/D',$q->external_key)
                && strcasecmp($q->customer_email,$data['recipient'])===0,409);
            abort_if(DB::table('quotation_email_deliveries')->where('sales_quotation_id',$quotation)->exists(),409);
            $disk=Storage::disk('local');
            $path='private-quotation-pdfs/'.$q->external_key.'.pdf';
            abort_unless($disk->exists($path),409);
            $bytes=$disk->get($path);
            $event=DB::table('sales_quotation_events')->where('sales_quotation_id',$quotation)->where('event','pdf_generated')->latest('id')->first();
            $details=$event?json_decode($event->details,true):[];
            abort_unless(is_string($bytes) && strlen($bytes)<=10485760 && str_starts_with($bytes,'%PDF-')
                && ($details['reference']??null)===$q->erp_reference
                && ($details['sha256']??null)===$data['pdf_sha256']
                && hash_equals($data['pdf_sha256'],hash('sha256',$bytes)),409);
            $id=DB::table('quotation_email_deliveries')->insertGetId([
                'sales_quotation_id'=>$quotation,'authorized_by'=>$request->user()->id,'recipient'=>$data['recipient'],
                'subject'=>$data['subject'],'body'=>$data['body'],'pdf_sha256'=>$data['pdf_sha256'],
                'status'=>'write_uncertain','created_at'=>now(),'updated_at'=>now(),
            ]);
            return [$id,$bytes,preg_replace('/[^A-Za-z0-9._-]/','_',$q->erp_reference).'.pdf'];
        });
        try {
            $sent=Mail::raw($data['body'],function ($message) use ($data,$bytes,$name) {
                $message->to($data['recipient'])->subject($data['subject'])->attachData($bytes,$name,['mime'=>'application/pdf']);
            });
            if (!$sent) throw new \RuntimeException('Mail transport did not confirm submission.');
            DB::transaction(function () use ($id,$quotation,$request) {
                DB::table('quotation_email_deliveries')->where('id',$id)->where('status','write_uncertain')->update([
                    'status'=>'submitted','sent_at'=>now(),'updated_at'=>now(),
                ]);
                DB::table('sales_quotation_events')->insert([
                    'sales_quotation_id'=>$quotation,'actor_id'=>$request->user()->id,'event'=>'email_submitted',
                    'details'=>json_encode(['delivery_id'=>$id],JSON_THROW_ON_ERROR),'created_at'=>now(),
                ]);
            });
        } catch (\Throwable) {
            return back()->withErrors(['email'=>'Delivery uncertain. Check mail records before any resend.']);
        }
        return redirect()->route('admin.quotations.index');
    }
}
