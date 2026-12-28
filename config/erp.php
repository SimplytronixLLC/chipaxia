<?php

return [
    'quotation_email_enabled' => env('ERP_QUOTATION_EMAIL_ENABLED', false),
    'enabled' => env('ERP_ENABLED', false),
    'writes_enabled' => env('ERP_WRITES_ENABLED', false),
    'connect_timeout' => 5,
    'timeout' => 15,
    'base_url' => env('ERP_BASE_URL', env('ERP_INDIA_BASE_URL', 'http://dolibarr-india.test/api/index.php')),
    'api_key' => env('ERP_API_KEY', env('ERP_INDIA_API_KEY')),
    'base_currency' => env('ERP_BASE_CURRENCY', 'USD'),
];
