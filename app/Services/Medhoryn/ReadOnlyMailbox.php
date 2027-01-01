<?php

namespace App\Services\Medhoryn;

use RuntimeException;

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

    /**
     * Probe a mailbox without changing messages.
     * @return array{uid_validity: int, messages: int}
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
            $status = @imap_status($connection, $settings['endpoint'], SA_UIDVALIDITY | SA_MESSAGES);
            if ($status === false || ! isset($status->uidvalidity, $status->messages)) {
                throw new RuntimeException('Mailbox status unavailable.');
            }

            return ['uid_validity' => (int) $status->uidvalidity, 'messages' => (int) $status->messages];
        } finally {
            imap_close($connection);
        }
    }
}
