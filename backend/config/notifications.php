<?php

return [
    'push_enabled' => false, // Native provider integration is gated at B24.
    'project' => env('PUSH_PROJECT', 'marketcrm-local'),
    'environment' => env('PUSH_ENVIRONMENT', 'local'),
    'push_ttl_seconds' => 86400,
    'lease_seconds' => 120,
    'max_attempts' => 10,
    // PaymentsServiceProvider registers correction/refund types and finance only for the full schema profile.
    'categories' => ['purchase', 'transfer', 'cost', 'stocktake', 'shift'],
];
