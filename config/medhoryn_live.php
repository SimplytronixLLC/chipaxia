<?php
return [
    'core_schedule' => env('MEDHORYN_CORE_SCHEDULE', false),
    'enabled' => env('MEDHORYN_LIVE_INBOX_ENABLED', false),
    'host' => env('MEDHORYN_LIVE_IMAP_HOST'),
    'password' => env('MEDHORYN_LIVE_IMAP_PASSWORD'),
];
