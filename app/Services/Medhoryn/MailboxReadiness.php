<?php

namespace App\Services\Medhoryn;

final class MailboxReadiness
{
    /** @return array<string, bool> */
    public function checks(): array
    {
        return [
            'engine_enabled' => (bool) config('medhoryn.enabled'),
            'historical_sync_enabled' => (bool) config('medhoryn.historical_sync'),
            'imap_extension' => extension_loaded('imap'),
            'tls_extension' => extension_loaded('openssl'),
            'info_configured' => filled(config('medhoryn.mailboxes.info.username')) && filled(config('medhoryn.mailboxes.info.password')),
            'sales_configured' => filled(config('medhoryn.mailboxes.sales.username')) && filled(config('medhoryn.mailboxes.sales.password')),
        ];
    }
}
