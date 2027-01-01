<?php

return [
    'shadow_training_enabled' => env('MEDHORYN_SHADOW_TRAINING_ENABLED', false),
    'reply_excerpt_enabled' => env('MEDHORYN_REPLY_EXCERPT_ENABLED', false),
    'attachment_retention_days' => max(30, (int) env('MEDHORYN_ATTACHMENT_RETENTION_DAYS', 365)),
    'attachment_storage_limit_bytes' => (int) env('MEDHORYN_ATTACHMENT_STORAGE_LIMIT_BYTES', 536870912),
    'enabled' => env('MEDHORYN_ENABLED', false),
    'historical_sync' => env('MEDHORYN_HISTORICAL_SYNC_ENABLED', false),
    'schedule_enabled' => env('MEDHORYN_SCHEDULE_ENABLED', false),
    'mailboxes' => [
        'info' => ['username' => env('MEDHORYN_INFO_USERNAME'), 'password' => env('MEDHORYN_INFO_PASSWORD')],
        'sales' => ['username' => env('MEDHORYN_SALES_USERNAME'), 'password' => env('MEDHORYN_SALES_PASSWORD')],
    ],
    'imap_host' => 'mail.simplytronix.com',
    'deferred_recovery_enabled' => env('MEDHORYN_DEFERRED_RECOVERY_ENABLED', false),
    'deferred_message_max_bytes' => max(2097152, min(8388608, (int) env('MEDHORYN_DEFERRED_MESSAGE_MAX_BYTES', 4194304))),
    'pdf_extraction_enabled' => env('MEDHORYN_PDF_EXTRACTION_ENABLED', false),
    'pdf_binary' => env('MEDHORYN_PDF_BINARY', '/usr/bin/pdftotext'),
    'outreach' => false,
    'batch_size' => (int) env('MEDHORYN_BATCH_SIZE', 250),
    'max_import_rows' => 10000,
];
