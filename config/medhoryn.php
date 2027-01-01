<?php

return [
    'enabled' => env('MEDHORYN_ENABLED', false),
    'historical_sync' => env('MEDHORYN_HISTORICAL_SYNC_ENABLED', false),
    'schedule_enabled' => env('MEDHORYN_SCHEDULE_ENABLED', false),
    'mailboxes' => [
        'info' => ['username' => env('MEDHORYN_INFO_USERNAME'), 'password' => env('MEDHORYN_INFO_PASSWORD')],
        'sales' => ['username' => env('MEDHORYN_SALES_USERNAME'), 'password' => env('MEDHORYN_SALES_PASSWORD')],
    ],
    'imap_host' => 'mail.simplytronix.com',
    'outreach' => false,
    'batch_size' => (int) env('MEDHORYN_BATCH_SIZE', 250),
    'max_import_rows' => 10000,
];
