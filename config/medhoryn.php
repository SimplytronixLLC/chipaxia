<?php

return [
    'enabled' => env('MEDHORYN_ENABLED', false),
    'historical_sync' => false,
    'outreach' => false,
    'batch_size' => (int) env('MEDHORYN_BATCH_SIZE', 250),
    'max_import_rows' => 10000,
];
