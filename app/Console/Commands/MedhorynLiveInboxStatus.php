<?php
namespace App\Console\Commands;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
final class MedhorynLiveInboxStatus extends Command {
 protected $signature='medhoryn:live-inbox-status';
 protected $description='Show live inbox staging counts without exposing message content';
 public function handle(): int {
  $this->line(json_encode(['pending_review'=>DB::table('medhoryn_live_messages')->where('status','pending_review')->count(),'checkpoint'=>DB::table('medhoryn_live_checkpoints')->where('mailbox','chipaxia')->first(),'outreach'=>config('medhoryn.outreach')],JSON_THROW_ON_ERROR));
  return self::SUCCESS;
 }
}
