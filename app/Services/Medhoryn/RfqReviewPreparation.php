<?php
namespace App\Services\Medhoryn;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;
final class RfqReviewPreparation {
 public function __construct(private RfqCandidateExtractor $extractor, private ReplyReviewQueue $reviews) {}
 public function stage(int $contactId, string $source, string $text): array {
  if (!config('medhoryn.enabled') || config('medhoryn.outreach')) throw new RuntimeException('Requires enabled engine and disabled outreach.');
  if (trim($source)==='' || strlen($source)>1024 || strlen($text)>16000) throw new InvalidArgumentException('Invalid message bounds.');
  $result=$this->extractor->extract($text);
  return DB::transaction(function() use ($contactId,$source,$text,$result) {
   $contact=DB::table('medhoryn_contacts')->where('id',$contactId)->lockForUpdate()->first();
   if (!$contact) throw new InvalidArgumentException('Unknown contact.');
   $this->reviews->stage($contactId,$source,$text,now());
   $blocked=$contact->suppressed_at!==null || $result['intent']==='suppression_review' || DB::table('medhoryn_contact_evidence')->where('contact_id',$contactId)->where('kind','unsubscribe')->exists() || DB::table('medhoryn_reply_reviews')->where('contact_id',$contactId)->where('intent','suppression_review')->where('status','pending')->exists();
   if ($blocked) DB::table('medhoryn_outreach_drafts')->where('contact_id',$contactId)->update(['status'=>'blocked','updated_at'=>now()]);
   $created=0; $duplicates=0;
   if (!$blocked) foreach ($result['items'] as $item) {
    $fingerprint=hash('sha256',json_encode([$contactId,$source,strtoupper($item['part_number']),$item['quantity']],JSON_THROW_ON_ERROR));
    $n=DB::table('medhoryn_rfq_candidates')->insertOrIgnore($item+['contact_id'=>$contactId,'source_fingerprint'=>$fingerprint,'status'=>'pending_review','created_at'=>now(),'updated_at'=>now()]);
    $created+=$n; $duplicates+=1-$n;
   }
   return ['intent'=>$result['intent'],'created'=>$created,'duplicates'=>$duplicates,'blocked'=>$blocked];
  });
 }
}
