<?php

namespace App\Services\Medhoryn;

use RuntimeException;
use Illuminate\Support\Facades\DB;

final class ReadOnlyMailbox
{
    /** @return array{username: string, password: string, endpoint: string} */
    public function connectionSettings(string $mailbox, string $folder): array
    {
        if (! config('medhoryn.enabled') || ! config('medhoryn.historical_sync')) {
            throw new RuntimeException('Historical mailbox access is disabled.');
        }

        if (! in_array($mailbox, ['info', 'sales'], true) || ! preg_match('/^[A-Za-z0-9 ._\\/-]{1,100}$/D', $folder)) {
            throw new RuntimeException('Invalid mailbox or folder.');
        }

        $username = config('medhoryn.mailboxes.'.$mailbox.'.username');
        $password = config('medhoryn.mailboxes.'.$mailbox.'.password');

        if (! is_string($username) || $username !== $mailbox.'@simplytronix.com' || ! is_string($password) || $password === '') {
            throw new RuntimeException('Mailbox credentials are not configured.');
        }

        return [
            'username' => $username,
            'password' => $password,
            'endpoint' => '{mail.simplytronix.com:993/imap/ssl/validate-cert}'.$folder,
        ];
    }

    /** @return list<array{folder: string, selectable: bool, supported: bool}> */
    public function folders(string $mailbox): array
    {
        $settings = $this->connectionSettings($mailbox, 'INBOX');
        if (! extension_loaded('imap')) {
            throw new RuntimeException('PHP IMAP extension is unavailable.');
        }
        $root = '{mail.simplytronix.com:993/imap/ssl/validate-cert}';
        $connection = @imap_open($settings['endpoint'], $settings['username'], $settings['password'], OP_READONLY, 1);
        if ($connection === false) {
            throw new RuntimeException('Read-only mailbox connection failed.');
        }
        try {
            $folders = imap_getmailboxes($connection, $root, '*');
            if ($folders === false) {
                throw new RuntimeException('Mailbox folder listing unavailable.');
            }
            $result = [];
            foreach ($folders as $folder) {
                $name = preg_replace('/^\\{[^}]+\\}/', '', (string) $folder->name) ?? '';
                $result[] = [
                    'folder' => $name,
                    'selectable' => ((int) $folder->attributes & LATT_NOSELECT) === 0,
                    'supported' => preg_match('/^[A-Za-z0-9 ._\\/-]{1,100}$/D', $name) === 1,
                ];
            }
            return $result;
        } finally {
            imap_close($connection);
        }
    }

    /**
     * Probe a mailbox without changing messages.
     * @return array{uid_validity: int, messages: int, snapshot_uid: int}
     */
    public function probe(string $mailbox, string $folder): array
    {
        $settings = $this->connectionSettings($mailbox, $folder);
        if (! extension_loaded('imap')) {
            throw new RuntimeException('PHP IMAP extension is unavailable.');
        }

        $connection = @imap_open($settings['endpoint'], $settings['username'], $settings['password'], OP_READONLY, 1);
        if ($connection === false) {
            throw new RuntimeException('Read-only mailbox connection failed.');
        }

        try {
            $status = @imap_status($connection, $settings['endpoint'], SA_UIDVALIDITY | SA_MESSAGES | SA_UIDNEXT);
            if ($status === false || ! isset($status->uidvalidity, $status->messages, $status->uidnext)) {
                throw new RuntimeException('Mailbox status unavailable.');
            }

            return ['uid_validity' => (int) $status->uidvalidity, 'messages' => (int) $status->messages, 'snapshot_uid' => max(0, (int) $status->uidnext - 1)];
        } finally {
            imap_close($connection);
        }
    }

    /** @return array{header: string, body: string} */
    public function readDeferred(string $mailbox, string $folder, int $validity, int $uid): array
    {
        $settings = $this->connectionSettings($mailbox, $folder);
        if (! config('medhoryn.deferred_recovery_enabled') || ! extension_loaded('imap') || $uid < 1 || $validity < 1) {
            throw new RuntimeException('Deferred recovery unavailable.');
        }
        $limit = max(2097152, min(8388608, (int) config('medhoryn.deferred_message_max_bytes')));
        $connection = @imap_open($settings['endpoint'], $settings['username'], $settings['password'], OP_READONLY, 1);
        if ($connection === false) {
            throw new RuntimeException('Read-only mailbox connection failed.');
        }
        try {
            $status = @imap_status($connection, $settings['endpoint'], SA_UIDVALIDITY);
            if ($status === false || (int) ($status->uidvalidity ?? 0) !== $validity) {
                throw new RuntimeException('Mailbox UID validity changed.');
            }
            $overview = imap_fetch_overview($connection, (string) $uid, FT_UID);
            if (! is_array($overview) || ! isset($overview[0]->size) || (int) $overview[0]->size > $limit) {
                throw new RuntimeException('Deferred message unavailable or exceeds configured limit.');
            }
            $header = imap_fetchheader($connection, $uid, FT_UID);
            $body = imap_body($connection, $uid, FT_UID | FT_PEEK);
            if ($header === false || $body === false || strlen($header) + strlen($body) > $limit) {
                throw new RuntimeException('Deferred message read failed or exceeded limit.');
            }
            return ['header' => $header, 'body' => $body];
        } finally {
            imap_close($connection);
        }
    }

    /**
     * Read a bounded UID window without changing message flags.
     * @return array{uid_validity: int, next_uid: int, complete: bool, messages: list<array{uid: int, header: string, body: string}>}
     */
    public function readWindow(string $mailbox, string $folder, int $afterUid, int $limit = 20, ?int $snapshotUid = null): array
    {
        $settings = $this->connectionSettings($mailbox, $folder);
        if (! extension_loaded('imap') || $afterUid < 0 || $limit < 1 || $limit > 50) {
            throw new RuntimeException('Invalid mailbox read configuration.');
        }

        $connection = @imap_open($settings['endpoint'], $settings['username'], $settings['password'], OP_READONLY, 1);
        if ($connection === false) {
            throw new RuntimeException('Read-only mailbox connection failed.');
        }

        try {
            $status = @imap_status($connection, $settings['endpoint'], SA_UIDVALIDITY | SA_UIDNEXT);
            if ($status === false || ! isset($status->uidvalidity, $status->uidnext)) {
                throw new RuntimeException('Mailbox UID status unavailable.');
            }

            $end = min($snapshotUid ?? PHP_INT_MAX, (int) $status->uidnext - 1);
            $last = min($afterUid + $limit, $end);
            $messages = [];
            $cursor = $afterUid;
            $bytes = 0;
            for ($uid = $afterUid + 1; $uid <= $last; $uid++) {
                $sequence = imap_msgno($connection, $uid);
                if ($sequence === 0) {
                    $cursor = $uid;
                    continue;
                }
                $overview = imap_fetch_overview($connection, (string) $uid, FT_UID);
                if (! is_array($overview) || ! isset($overview[0]->size)) {
                    throw new RuntimeException('Message metadata unavailable.');
                }
                $size = (int) $overview[0]->size;
                if ($size > 2097152) {
                    DB::table('medhoryn_deferred_messages')->insertOrIgnore([
                        'mailbox' => $mailbox,
                        'folder' => $folder,
                        'uid_validity' => (int) $status->uidvalidity,
                        'uid' => $uid,
                        'bytes' => $size,
                        'status' => 'oversized_review',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    $cursor = $uid;
                    continue;
                }
                if ($messages !== [] && $bytes + $size > 4194304) {
                    break;
                }
                $header = imap_fetchheader($connection, $uid, FT_UID);
                $body = imap_body($connection, $uid, FT_UID | FT_PEEK);
                if ($header === false || $body === false) {
                    throw new RuntimeException('Historical message read failed.');
                }
                $actualBytes = strlen($header) + strlen($body);
                if ($actualBytes > 2097152) {
                    DB::table('medhoryn_deferred_messages')->insertOrIgnore([
                        'mailbox' => $mailbox,
                        'folder' => $folder,
                        'uid_validity' => (int) $status->uidvalidity,
                        'uid' => $uid,
                        'bytes' => $actualBytes,
                        'status' => 'oversized_review',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    $cursor = $uid;
                    continue;
                }
                if ($messages !== [] && $bytes + $actualBytes > 4194304) {
                    break;
                }
                $bytes += $actualBytes;
                $messages[] = ['uid' => $uid, 'header' => $header, 'body' => $body];
                $cursor = $uid;
            }

            return [
                'uid_validity' => (int) $status->uidvalidity,
                'next_uid' => $cursor,
                'complete' => $cursor >= $end,
                'messages' => $messages,
            ];
        } finally {
            imap_close($connection);
        }
    }
}
