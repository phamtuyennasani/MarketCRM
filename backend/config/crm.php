<?php

$crmTestDatabaseNames = env('CRM_TEST_DATABASES', 'marketcrm_test,marketcrm_browser_test');
$crmTestHostNames = env('CRM_TEST_HOSTS', '127.0.0.1,localhost');
if (! is_string($crmTestDatabaseNames) || ! is_string($crmTestHostNames)) {
    throw new InvalidArgumentException('CRM_TEST_DATABASES và CRM_TEST_HOSTS phải là danh sách chuỗi phân cách bằng dấu phẩy.');
}

return [
    'schema_profile' => env('CRM_SCHEMA_PROFILE', 'core'),
    'business_timezone' => env('CRM_BUSINESS_TIMEZONE', 'Asia/Ho_Chi_Minh'),
    'supplier_cost_due_days' => (int) env('CRM_SUPPLIER_COST_DUE_DAYS', 2),
    'development_password' => env('CRM_DEVELOPMENT_PASSWORD'),
    'auth_token_ttl_days' => (int) env('CRM_AUTH_TOKEN_TTL_DAYS', 30),
    'offline_read_ttl_minutes' => (int) env('CRM_OFFLINE_READ_TTL_MINUTES', 480),
    'test_databases' => array_filter(explode(',', $crmTestDatabaseNames)),
    'test_hosts' => array_filter(explode(',', $crmTestHostNames)),
];
