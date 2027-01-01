<?php

return [
    'enabled' => env('NEXVARY_NOTIFY_ENABLED', false),
    'url' => env('NEXVARY_NOTIFY_URL'),
    'app_id' => env('NEXVARY_NOTIFY_APP_ID'),
    'token' => env('NEXVARY_NOTIFY_TOKEN'),
    'timeout' => env('NEXVARY_NOTIFY_TIMEOUT', 3),
    'environment' => env('NEXVARY_NOTIFY_ENVIRONMENT', 'testing'),
];
