<?php

return [
    // The agent does nothing until a key is set.
    'mouser_key' => env('MOUSER_API_KEY'),

    // Scheduled and manual runs share this limit. Mouser allows 1,000 a day per key.
    'daily_calls' => (int) env('HARVEST_DAILY_CALLS', 200),

    // Used to read datasheets (part of poppler-utils). Give the full path if it is not found.
    'pdftotext' => env('PDFTOTEXT_PATH', 'pdftotext'),

    // Time of the daily run, in the app's timezone.
    'run_at' => env('HARVEST_RUN_AT', '02:00'),
];
