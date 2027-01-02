<?php
namespace App\Services\Medhoryn;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;
final class InboundMessage {
 public function __construct(private RfqReviewPreparation $review) {}
 // Input must come from an authorized, trusted mailbox adapter, not a public endpoint.
 public function process(string $source, string $sender, string $body): array {
  if (!config('medhoryn.enabled') || config('medhoryn.outreach')) throw new RuntimeException('Requires enabled engine and disabled outreach.');
  $sender = strtolower(trim($sender));
  if (!filter_var($sender,FILTER_VALIDATE_EMAIL) || trim($source)==='' || strlen($source)>1024 || strlen($body)>16000 || trim($body)==='') throw new InvalidArgumentException('Invalid message input.');
  $key=hash('sha256','chipaxia-inbound-v1:'.$source);
  return DB::transaction(function() use($key,$sender,$body) {
   $inserted=DB::table('medhoryn_inbound_receipts')->insertOrIgnore(['fingerprint'=>$key,'status'=>'processing','created_at'=>now(),'updated_at'=>now()]);
   if (!$inserted) return ['status'=>'duplicate'];
   $contacts=DB::table('medhoryn_contacts')->whereRaw('LOWER(email) = ?',[$sender])->limit(2)->get(['id']);
   $result=['status'=>'unmatched_review']; $contactId=null;
   if ($sender==='no-reply@chipaxia.com') $result=['status'=>'system_sender_review'];
   elseif ($contacts->count()>1) $result=['status'=>'ambiguous_review'];
   elseif ($contacts->count()===1) {
    $contactId=(int)$contacts->first()->id;
    $result=$this->review->stage($contactId,'inbound:'.$key,$body)+['status'=>'staged'];
   }
   DB::table('medhoryn_inbound_receipts')->where('fingerprint',$key)->update(['contact_id'=>$contactId,'status'=>$result['status'],'intent'=>$result['intent']??null,'updated_at'=>now()]);
   return $result;
  },3);
 }
}
