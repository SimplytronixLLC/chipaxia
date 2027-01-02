<?php
namespace App\Services\Medhoryn;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use RuntimeException;
final class LiveInboxStore {
 public function cursor(int $validity): int {
  if ($validity < 1) throw new RuntimeException('Invalid UIDVALIDITY');
  DB::table('medhoryn_live_checkpoints')->insertOrIgnore(['mailbox'=>'chipaxia','uid_validity'=>$validity,'last_uid'=>0,'created_at'=>now(),'updated_at'=>now()]);
  $row=DB::table('medhoryn_live_checkpoints')->where('mailbox','chipaxia')->first();
  if ((int)$row->uid_validity !== $validity) throw new RuntimeException('UIDVALIDITY changed; review required');
  return (int)$row->last_uid;
 }
 public function store(int $validity,int $uid,string $raw): void {
  if ($uid<1 || $raw==='' || strlen($raw)>2097152) throw new RuntimeException('Message outside permitted limits');
  $this->persist($validity,$uid,$raw,'pending_review');
 }
 public function deferOversized(int $validity,int $uid): void {
  if ($uid<1) throw new RuntimeException('Invalid UID');
  $this->persist($validity,$uid,null,'oversized_review');
 }
 private function persist(int $validity,int $uid,?string $raw,string $status): void {
  DB::transaction(function() use($validity,$uid,$raw,$status){
   $row=DB::table('medhoryn_live_checkpoints')->where('mailbox','chipaxia')->lockForUpdate()->first();
   if (!$row || (int)$row->uid_validity!==$validity) throw new RuntimeException('Checkpoint mismatch');
   if ($uid <= (int)$row->last_uid) return;
   DB::table('medhoryn_live_messages')->insert(['mailbox'=>'chipaxia','uid_validity'=>$validity,'uid'=>$uid,'encrypted_message'=>$raw === null ? null : Crypt::encryptString($raw),'status'=>$status,'created_at'=>now(),'updated_at'=>now()]);
   DB::table('medhoryn_live_checkpoints')->where('mailbox','chipaxia')->update(['last_uid'=>$uid,'updated_at'=>now()]);
  });
 }
}
