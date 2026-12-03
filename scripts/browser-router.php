<?php

declare(strict_types=1);

// Test-only router for scripts/browser-isolated.php; no clock or domain override.
if (getenv('APP_ENV') !== 'testing' || getenv('CRM_BROWSER_ISOLATED') !== '1') {
    throw new RuntimeException('Use the isolated browser test runner.');
}
$public = realpath(dirname(__DIR__).'/backend/public');
$uri = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/');
$file = realpath($public.$uri);
if ($uri !== '/' && $file !== false && str_starts_with($file, $public.DIRECTORY_SEPARATOR) && is_file($file)) {
    return false;
}
require $public.'/index.php';
