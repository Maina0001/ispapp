<?php

return [
    'router' => [
        'ip'       => env('MIKROTIK_HOST'),
        'port'     => (int) env('MIKROTIK_PORT', 8728),
        'user'     => env('MIKROTIK_USER'),
        'pass'     => env('MIKROTIK_PASSWORD'),
        'use_ssl'  => (bool) env('MIKROTIK_SSL', false),
    ],
];
