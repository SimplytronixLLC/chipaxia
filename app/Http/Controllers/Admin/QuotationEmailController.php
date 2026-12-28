<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

final class QuotationEmailController extends Controller
{
    public function send(Request $request,int $quotation, \App\Services\Erp\DolibarrClient $client)
    {
        $data=$request->validate([
            'confirmed'=>'required|accepted','recipient'=>'required|email:rfc|max:254',
            'subject'=>'required|string|max:200|not_regex:/[\\r\\n]/',
            'body'=>'required|string|max:12000','pdf_sha256'=>'required|regex:/^[a-f0-9]{64}$/D',
        ]);
        abort_unless(config('erp.enabled') && config('erp.quotation_email_enabled',false),503);
        abort_unless(config('mail.mailers.'.config('mail.default').'.transport')==='smtp',503);
        $snapshot=DB::table('sales_quotations')->where('id',$quotation)->first();
        abort_unless($snapshot,404);
        abort_unless($snapshot->status==='approved' && $snapshot->erp_validation_status==='validated'
            && $snapshot->erp_sync_status==='synced' && $snapshot->erp_payload && $snapshot->external_key
            && $snapshot->valid_until>=now()->format('Y-m-d'),409);
        try {
            $saved=$client->customerQuotation($snapshot->external_key);
            if (!$saved || ($saved['proposal_status']??null)!==1
                || ($saved['proposal_reference']??null)!==$snapshot->erp_reference) {
                throw new \RuntimeException('ERP quotation changed.');
            }
            require_once base_path('integrations/dolibarr/CustomerQuotationVerifier.php');
            $saved['proposal_status']=0;
            \CustomerQuotationVerifier::verify(json_decode($snapshot->erp_payload,true,512,JSON_THROW_ON_ERROR),$saved,(int)$snapshot->erp_proposal_id);
        } catch (\Throwable) {
            return back()->withErrors(['email'=>'ERP quotation could not be verified. No email sent.']);
        }
        [$id,$bytes,$name]=DB::transaction(function () use ($request,$quotation,$data,$snapshot) {
            $q=DB::table('sales_quotations')->where('id',$quotation)->lockForUpdate()->first();
            abort_unless($q,404);
            abort_unless($q->erp_payload===$snapshot->erp_payload && $q->external_key===$snapshot->external_key && $q->erp_reference===$snapshot->erp_reference && $q->erp_proposal_id===$snapshot->erp_proposal_id && $q->valid_until>=now()->format('Y-m-d'),409);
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
                $message->getSymfonyMessage()->html(self::formatBody($data['body']));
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

    private static function formatBody(string $body): string
    {
        $escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $table = static function (array $headers, array $values) use ($escape): string {
            $html = '<table cellpadding="7" cellspacing="0" style="border-collapse:collapse;width:100%;margin:8px 0 16px;font-size:13px"><thead><tr>';
            foreach ($headers as $header) {
                $html .= '<th scope="col" style="border:1px solid #cbd5e1;background:#17365d;color:#ffffff;text-align:left">'.$escape($header).'</th>';
            }
            $html .= '</tr></thead><tbody><tr>';
            foreach ($values as $value) {
                $html .= '<td style="border:1px solid #cbd5e1;vertical-align:top">'.$escape($value).'</td>';
            }
            return $html.'</tr></tbody></table>';
        };
        $html = '<div style="font-family:Arial,sans-serif;color:#1f2937;font-size:14px;line-height:1.5">';
        $body = str_replace(["\r\n", "\r"], "\n", $body);
        foreach (preg_split('/\n[ \t]*\n/', $body) as $block) {
            $lines = explode("\n", $block);
            $labels = ['Part Number','Manufacturer','Quantity','Date Code','Lead Time','Condition','Packaging','Unit Price','Line Subtotal','Tax','Line Total'];
            $headers = [];
            $values = [];
            if (count($lines) === 12 && preg_match('/^Line [0-9]+$/D', $lines[0])) {
                foreach ($labels as $i => $label) {
                    $pattern = $label === 'Tax' ? '/^(Tax \([0-9]+\.[0-9]{2}%\)): (.*)$/D' : '/^('.preg_quote($label, '/').'): (.*)$/D';
                    if (!preg_match($pattern, $lines[$i+1], $match)) {
                        break;
                    }
                    $headers[] = $match[1];
                    $values[] = $match[2];
                }
            }
            if (count($headers) === count($labels)) {
                $html .= '<p style="font-weight:bold;margin-bottom:4px">'.$escape($lines[0]).'</p>';
                $html .= $table(array_slice($headers,0,7),array_slice($values,0,7));
                $html .= $table(array_slice($headers,7),array_slice($values,7));
            } else {
                $html .= '<p style="margin:0 0 14px">'.nl2br($escape($block), false).'</p>';
            }
        }
        return $html.'</div>';
    }
}
