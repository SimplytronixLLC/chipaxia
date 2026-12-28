<?php

return [
    'enabled' => env('ERP_ENABLED', false),
    'connect_timeout' => 5,
    'timeout' => 15,

    'entities' => [
        'india' => [
            'enabled' => env('ERP_INDIA_ENABLED', false),
            'base_url' => env('ERP_INDIA_BASE_URL', 'http://dolibarr-india.test/api/index.php'),
            'api_key' => env('ERP_INDIA_API_KEY'),
            'currency' => 'INR',
        ],
        'usa' => [
            'enabled' => env('ERP_USA_ENABLED', false),
            'base_url' => env('ERP_USA_BASE_URL'),
            'api_key' => env('ERP_USA_API_KEY'),
            'currency' => 'USD',
        ],
    ],
];
