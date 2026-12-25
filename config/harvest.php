<?php

return [
    // The agent does nothing until a key is set.
    'mouser_key' => env('MOUSER_API_KEY'),
    'mouser_show_on_site' => (bool) env('MOUSER_SHOW_ON_SITE', false),

    // Scheduled and manual runs share this limit. Mouser allows 1,000 a day per key.
    'daily_calls' => (int) env('HARVEST_DAILY_CALLS', 750),

    // Used to read datasheets (part of poppler-utils). Give the full path if it is not found.
    'pdftotext' => env('PDFTOTEXT_PATH', 'pdftotext'),

    'digikey' => [
        'client_id' => env('DIGIKEY_CLIENT_ID'),
        'client_secret' => env('DIGIKEY_CLIENT_SECRET'),
        'credentials' => array_map(fn ($n) => [
            'id' => env('DIGIKEY_CLIENT_ID_'.$n),
            'secret' => env('DIGIKEY_CLIENT_SECRET_'.$n),
        ], range(1, 6)),
        'daily_calls' => (int) env('DIGIKEY_DAILY_CALLS', 1000),
        // Turn on only with DigiKey's written approval to show their data.
        'show_on_site' => (bool) env('DIGIKEY_SHOW_ON_SITE', false),
    ],

    'automation' => [
        'enabled' => (bool) env('HARVEST_AUTOMATION_ENABLED', false),
        'batch_size' => (int) env('HARVEST_AUTOMATION_BATCH_SIZE', 20),
        'ca_reserve' => (int) env('HARVEST_CA_RESERVE', 100),
    ],

    'catalog_expansion' => [
        'enabled' => (bool) env('CATALOG_EXPANSION_ENABLED', false),
        'source' => env('CATALOG_EXPANSION_SOURCE', 'both'),
        'daily_requests' => (int) env('CATALOG_EXPANSION_DAILY_REQUESTS', 50),
    ],

    'discovery_schedule' => [
        'local' => (bool) env('IC_DISCOVERY_SCHEDULE', false),
        'external' => (bool) env('IC_EXTERNAL_SCHEDULE', false),
        'ordering' => (bool) env('IC_ORDERING_SCHEDULE', false),
        'source' => env('IC_DISCOVERY_SOURCE', 'both'),
    ],

    // Time of the daily run, in the app's timezone.
    'run_at' => env('HARVEST_RUN_AT', '02:00'),
];
