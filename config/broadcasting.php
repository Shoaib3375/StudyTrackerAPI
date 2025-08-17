<?php

return [
    'default' => env('BROADCAST_DRIVER', 'redis'),

    'connections' => [
        'redis' => [
            'driver' => 'redis',
            'connection' => 'default',
            'queue' => [
                'default' => 'realtime'
            ]
        ],
        'reverb' => [
            'driver' => 'reverb',
            'app_id' => env('REVERB_APP_ID', 'studytrack'),
            'key' => env('REVERB_APP_KEY'),
            'secret' => env('REVERB_APP_SECRET'),
            'ssl_host' => env('REVERB_SSL_HOST'),
            'host' => env('REVERB_HOST', '127.0.0.1'),
            'port' => env('REVERB_PORT', 8080),
            'scheme' => env('REVERB_SCHEME', 'http'),
            'maximum_retries' => 3,
            'persistent' => true,
        ],
    ],
];
