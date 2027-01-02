<?php
namespace App\Console\Commands;

use App\Services\Medhoryn\LiveInboxStore;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Webklex\PHPIMAP\ClientManager;
use RuntimeException;

final class MedhorynLiveInboxSync extends Command
{
    protected $signature = 'medhoryn:live-inbox-sync {--probe : Verify connection without storing messages}';
    protected $description = 'Read-only Chipaxia inbox synchronization';

    public function handle(LiveInboxStore $store): int
    {
        if (!config('medhoryn.enabled') || config('medhoryn.outreach') || !config('medhoryn_live.enabled')) {
            $this->error('Live inbox is disabled.');
            return self::FAILURE;
        }
        $host = config('medhoryn_live.host');
        $password = config('medhoryn_live.password');
        if (!is_string($host) || !preg_match('/^[a-zA-Z0-9.-]+$/D', $host) || !is_string($password) || $password === '') {
            $this->error('Live inbox credentials are not configured.');
            return self::FAILURE;
        }
        $lock = Cache::lock('medhoryn:live-inbox-sync', 900);
        if (!$lock->get()) return self::FAILURE;
        $client = null;
        try {
            $client = (new ClientManager())->make([
                'host'=>$host, 'port'=>993, 'encryption'=>'ssl', 'validate_cert'=>true,
                'username'=>'no-reply@chipaxia.com', 'password'=>$password, 'protocol'=>'imap', 'timeout'=>20,
            ]);
            $client->connect();
            $protocol = $client->getConnection();
            $protocol->examineFolder('INBOX')->validatedData();
            $status = array_change_key_case($protocol->folderStatus('INBOX')->validatedData(), CASE_UPPER);
            $validity = (int)($status['UIDVALIDITY'] ?? 0);
            $end = (int)($status['UIDNEXT'] ?? 0)-1;
            if ($validity < 1 || $end < 0) throw new RuntimeException('Invalid mailbox status');
            if ($this->option('probe')) {
                $this->info('TLS mailbox probe successful. No messages stored.');
                return self::SUCCESS;
            }
            $cursor = $store->cursor($validity);
            if ($cursor >= $end) { $this->info('Inbox up to date.'); return self::SUCCESS; }
            $ids = $protocol->search(['UID '.($cursor+1).':'.$end])->validatedData();
            if (!is_array($ids)) throw new RuntimeException('Invalid UID response');
            $ids = array_unique(array_map(static function($id) use($cursor,$end) {
                if (!ctype_digit((string)$id) || (int)$id <= $cursor || (int)$id > $end) throw new RuntimeException('Invalid UID');
                return (int)$id;
            }, $ids));
            sort($ids, SORT_NUMERIC);
            $count=0;
            foreach (array_slice($ids,0,20) as $uid) {
                // Partial fetch limits memory; reject truncated messages rather than advancing.
                $data = $protocol->fetch(['RFC822.SIZE','BODY.PEEK[]<0.2097153>'], $uid)->validatedData();
                $row = $data[$uid] ?? null;
                if (!is_array($row)) throw new RuntimeException('Unexpected fetch response');
                $size = $row['RFC822.SIZE'] ?? null;
                $raw = $row['BODY[]<0>'] ?? $row['BODY[]'] ?? null;
                if (!is_numeric($size) || (int)$size < 1) throw new RuntimeException('Invalid message size');
                $current = array_change_key_case($protocol->folderStatus('INBOX')->validatedData(), CASE_UPPER);
                if ((int)($current['UIDVALIDITY']??0)!==$validity) throw new RuntimeException('UIDVALIDITY changed');
                if ((int)$size > 2097152) {
                    $store->deferOversized($validity,$uid);
                    continue;
                }
                if (!is_string($raw) || (int)$size !== strlen($raw)) throw new RuntimeException('Incomplete message');
                $store->store($validity,$uid,$raw);
                ++$count;
            }
            $this->info('Stored messages: '.$count);
            return self::SUCCESS;
        } catch (\Throwable $e) {
            // Never print credentials or message contents from protocol exceptions.
            $this->error('Inbox sync stopped safely. Check mailbox configuration, response compatibility and message limits.');
            return self::FAILURE;
        } finally {
            try { if ($client !== null) $client->disconnect(); } finally { $lock->release(); }
        }
    }
}
