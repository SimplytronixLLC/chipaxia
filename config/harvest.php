<?php

return [
    // The agent does nothing until a key is set.
    'mouser_key' => env('MOUSER_API_KEY'),

    // Mouser allows 1,000 calls a day per key. Keep headroom if the key is shared.
    'daily_calls' => (int) env('HARVEST_DAILY_CALLS', 200),

    // Manufacturer name as Mouser writes it => part number families to search.
    'manufacturers' => [
        'Texas Instruments' => ['TPS', 'LM', 'TLV', 'SN74', 'MSP430', 'OPA', 'ISO'],
        'Microchip Technology' => ['PIC16', 'PIC18', 'PIC32', 'ATMEGA', 'ATSAM', 'MCP'],
        'Infineon Technologies' => ['IRF', 'BSC', 'IPB', 'TLE', 'XMC', 'CY8C'],
        'Micron' => ['MT25', 'MT29', 'MT40', 'MT41', 'MT53'],
    ],
];
