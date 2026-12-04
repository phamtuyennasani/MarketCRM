<?php

return [
    'push_enabled' => (bool) env('PUSH_ENABLED', false),
    'push_driver' => env('PUSH_DRIVER', 'disabled'),
    'dispatch_after_commit' => (bool) env('PUSH_DISPATCH_AFTER_COMMIT', false),
    'broadcast_realtime' => (bool) env('NOTIFICATIONS_BROADCAST_REALTIME', true),
    'project' => env('PUSH_PROJECT', env('FCM_PROJECT_ID', 'marketcrm-local')),
    'environment' => env('PUSH_ENVIRONMENT', 'local'),
    'push_ttl_seconds' => (int) env('PUSH_TTL_SECONDS', 86400),
    'lease_seconds' => 120,
    'max_attempts' => 10,
    // PaymentsServiceProvider appends 'finance' when booting financial modules.
    'categories' => ['purchase', 'transfer', 'cost', 'stocktake', 'shift', 'sales', 'announcement'],
    'fcm' => [
        'project_id' => env('FCM_PROJECT_ID', ''),
        'credentials_path' => env('FCM_CREDENTIALS_PATH', ''),
        'credentials_json' => env('FCM_CREDENTIALS_JSON', ''),
        'token_uri' => env('FCM_TOKEN_URI', 'https://oauth2.googleapis.com/token'),
        'endpoint' => env('FCM_ENDPOINT', 'https://fcm.googleapis.com/v1/projects/{project}/messages:send'),
        'timeout_seconds' => (int) env('FCM_TIMEOUT_SECONDS', 10),
        'android_channel_id' => env('FCM_ANDROID_CHANNEL_ID', 'marketcrm_alerts'),
    ],
];
