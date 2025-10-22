<?php
return [
    'setting_alpha' => env('SETTING_ALPHA', true),
    'beta_feature_flag' => false,
    'gamma_service' => [
        'host' => '127.0.0.1',
        'port' => env('GAMMA_PORT', 8080),
        'timeout' => 30,
    ],
    'throttling_limit' => 100,
];
