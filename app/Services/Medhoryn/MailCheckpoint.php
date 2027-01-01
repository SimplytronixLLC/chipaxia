<?php

namespace App\Services\Medhoryn;

use Illuminate\Support\Facades\DB;
use RuntimeException;

final class MailCheckpoint
{
    public function cursor(string $mailbox, string $folder, int $validity): int
    {
        if ($validity < 1) {
            throw new RuntimeException('Invalid mailbox UID validity.');
        }

        DB::table('medhoryn_mail_checkpoints')->insertOrIgnore([
            'mailbox' => $mailbox,
            'folder' => $folder,
            'uid_validity' => $validity,
            'last_uid' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $checkpoint = DB::table('medhoryn_mail_checkpoints')->where('mailbox', $mailbox)->where('folder', $folder)->firstOrFail();
        if ((int) $checkpoint->uid_validity !== $validity) {
            throw new RuntimeException('Mailbox UID validity changed; review required.');
        }

        return (int) $checkpoint->last_uid;
    }

    public function snapshot(string $mailbox, string $folder, int $validity, int $end): int
    {
        $query = DB::table('medhoryn_mail_checkpoints')->where('mailbox', $mailbox)->where('folder', $folder)->where('uid_validity', $validity);
        (clone $query)->whereNull('snapshot_uid')->update(['snapshot_uid' => $end, 'updated_at' => now()]);
        return (int) $query->firstOrFail()->snapshot_uid;
    }

    public function complete(string $mailbox, string $folder, int $validity): void
    {
        DB::table('medhoryn_mail_checkpoints')->where('mailbox', $mailbox)->where('folder', $folder)
            ->where('uid_validity', $validity)->whereNull('completed_at')->whereColumn('last_uid', '>=', 'snapshot_uid')
            ->update(['completed_at' => now(), 'updated_at' => now()]);
    }

    public function advance(string $mailbox, string $folder, int $validity, int $uid): void
    {
        DB::table('medhoryn_mail_checkpoints')->where('mailbox', $mailbox)->where('folder', $folder)
            ->where('uid_validity', $validity)->where('last_uid', '<', $uid)
            ->update(['last_uid' => $uid, 'updated_at' => now()]);
    }
}
