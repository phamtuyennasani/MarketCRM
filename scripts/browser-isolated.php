<?php

declare(strict_types=1);

use Dotenv\Dotenv;
use Symfony\Component\Process\Process;

// One explicit environment is shared by HTTP and PHPUnit, including tests that
// extend a feature fixture rather than Laravel Dusk's base test case.
$root = dirname(__DIR__);
if (in_array('--help', $argv, true)) {
    echo "Usage: scripts/php.sh scripts/browser-isolated.php --env=PRIVATE_ENV --label=UNIQUE_LABEL [--group=crm-b19 | tests/Browser/ExampleTest.php] [--filter=method]\n";
    echo "Requires an isolated MySQL test database, APP_KEY, APP_URL on loopback, CRM_SCHEMA_PROFILE, CRM_TEST_DATABASES/CRM_TEST_HOSTS, and executable CHROME_BINARY/DUSK_CHROMEDRIVER_PATH.\n";
    echo "The environment file must be private (0600). Tests may recreate the allowlisted database. No driver download or development .env change is performed.\n";
    echo "Requires POSIX PHP with pcntl and posix (macOS/Linux); see scripts/browser-isolated.md.\n";
    exit(0);
}
require $root.'/backend/vendor/autoload.php';
require __DIR__.'/browser-process.php';
CrmBrowserProcess::assertSupported();
pcntl_async_signals(true);
foreach ([SIGINT, SIGTERM] as $signal) {
    pcntl_signal($signal, static function (): void {
        throw new RuntimeException('Isolated browser run interrupted.');
    });
}

$options = [];
$selection = [];
foreach (array_slice($argv, 1) as $argument) {
    if (preg_match('/\A--(env|label|group|filter)=(.+)\z/D', $argument, $match)) {
        if (array_key_exists($match[1], $options)) {
            throw new InvalidArgumentException('Duplicate option: '.$match[1]);
        }
        $options[$match[1]] = $match[2];
    } elseif (str_starts_with($argument, 'tests/Browser/') && str_ends_with($argument, '.php') && ! str_contains($argument, '..') && is_file($root.'/backend/'.$argument)) {
        $selection[] = $argument;
    } else {
        throw new InvalidArgumentException('Only documented options and existing browser test files are accepted.');
    }
}
$label = $options['label'] ?? '';
if (! preg_match('/\A[a-z0-9][a-z0-9-]{0,79}\z/D', $label)) {
    throw new InvalidArgumentException('A unique lowercase --label is required.');
}
$envPath = isset($options['env']) ? realpath($options['env']) : false;
if ($envPath === false || ! is_file($envPath) || (fileperms($envPath) & 0077) !== 0) {
    throw new InvalidArgumentException('An existing private --env file (0600) is required.');
}
if (isset($options['group'])) {
    if ($selection !== [] || ! preg_match('/\Acrm-[a-z0-9-]+\z/D', $options['group'])) {
        throw new InvalidArgumentException('Use one crm-* group or explicit browser files.');
    }
    $selection[] = '--group='.$options['group'];
}
if ($selection === []) {
    throw new InvalidArgumentException('Select a group or at least one browser test file.');
}
if (isset($options['filter'])) {
    if (! preg_match('/\A[A-Za-z0-9_]+\z/D', $options['filter'])) {
        throw new InvalidArgumentException('The filter must be one test method name.');
    }
    $selection[] = '--filter='.$options['filter'];
}
$envBytes = file_get_contents($envPath);
if ($envBytes === false) {
    throw new RuntimeException('Cannot read the private browser environment file.');
}
$parsed = Dotenv::parse($envBytes);
foreach (['APP_KEY', 'APP_URL', 'DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'CRM_SCHEMA_PROFILE', 'CRM_TEST_DATABASES', 'CRM_TEST_HOSTS'] as $required) {
    if (! isset($parsed[$required]) || $parsed[$required] === '') {
        throw new InvalidArgumentException('Missing environment setting: '.$required);
    }
}
if (($parsed['DB_CONNECTION'] ?? 'mysql') !== 'mysql' || ($parsed['DB_URL'] ?? '') !== '' || ($parsed['DB_SOCKET'] ?? '') !== '' || ! in_array($parsed['CRM_SCHEMA_PROFILE'], ['core', 'full'], true)) {
    throw new InvalidArgumentException('Explicit MySQL TCP configuration and a core/full profile are required.');
}
$url = parse_url($parsed['APP_URL']);
if (! is_array($url) || ($url['scheme'] ?? null) !== 'http' || ($url['host'] ?? null) !== '127.0.0.1' || ! isset($url['port']) || isset($url['user']) || isset($url['pass']) || isset($url['query']) || isset($url['fragment']) || ! in_array($url['path'] ?? '', ['', '/'], true) || $url['port'] < 1024 || $url['port'] === 9515) {
    throw new InvalidArgumentException('APP_URL must be http://127.0.0.1:PORT with an unprivileged explicit port.');
}
$port = $url['port'];
foreach ([$port, 9515] as $candidate) {
    $socket = @fsockopen('127.0.0.1', $candidate, timeout: 0.2);
    if ($socket !== false) {
        fclose($socket);
        throw new RuntimeException('Browser port already in use: '.$candidate);
    }
}
foreach (['CHROME_BINARY', 'DUSK_CHROMEDRIVER_PATH'] as $binary) {
    $parsed[$binary] ??= getenv($binary) ?: '';
    $parsed[$binary] = CrmBrowserProcess::executable($parsed[$binary]);
}
$storage = $root.'/.runtime/browser-'.$label;
if (file_exists($storage)) {
    throw new RuntimeException('Run label already exists; use a new label to preserve prior evidence.');
}
foreach (['bootstrap', 'framework/cache/data', 'framework/sessions', 'framework/views', 'logs', 'app/private', 'app/public'] as $directory) {
    if (! mkdir($storage.'/'.$directory, 0700, true) && ! is_dir($storage.'/'.$directory)) {
        throw new RuntimeException('Cannot create private run storage.');
    }
}
chmod($storage, 0700);
$environment = $parsed;
// These values must override both .env.testing and .env.browser in every child.
foreach ([
    'APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_URL' => '', 'DB_SOCKET' => '',
    'DB_PASSWORD' => $parsed['DB_PASSWORD'] ?? '', 'CRM_PAYMENTS_ENABLED' => $parsed['CRM_PAYMENTS_ENABLED'] ?? 'false',
    'APP_URL' => rtrim($parsed['APP_URL'], '/'), 'APP_CONFIG_CACHE' => $storage.'/bootstrap/config.php',
    'LARAVEL_STORAGE_PATH' => $storage, 'VIEW_COMPILED_PATH' => $storage.'/framework/views',
    'SESSION_DRIVER' => 'database', 'CACHE_STORE' => 'database', 'QUEUE_CONNECTION' => 'database',
    'MAIL_MAILER' => 'log', 'BCRYPT_ROUNDS' => '4', 'CRM_BROWSER_ISOLATED' => '1',
    'DUSK_DRIVER_URL' => 'http://127.0.0.1:9515',
    'CRM_TEST_PROGRESS_LOG' => 'browser-'.$label.'-progress.jsonl',
    'DUSK_DIAGNOSTICS_RUN' => 'browser-'.$label, 'DUSK_INPUT_DIAGNOSTICS' => 'true',
] as $name => $value) {
    $environment[$name] = $value;
}
foreach (['EVENTS', 'PACKAGES', 'SERVICES', 'ROUTES'] as $cache) {
    $environment['APP_'.$cache.'_CACHE'] = $storage.'/bootstrap/'.strtolower($cache).'.php';
}
$prefix = $root.'/backend/storage/logs/browser-'.$label;
foreach (glob($prefix.'-*') ?: [] as $existing) {
    throw new RuntimeException('Evidence already exists for this label.');
}
// A run-private config snapshot also prevents absent settings from falling back
// differently through Dusk's .env.browser and feature tests' .env.testing.
$cache = new Process([PHP_BINARY, 'artisan', 'config:cache'], $root.'/backend', $environment, timeout: 30);
$cache->mustRun();
$guard = new Process([PHP_BINARY, 'artisan', 'crm:assert-test-database'], $root.'/backend', $environment, timeout: 30);
$guard->mustRun();
echo "Isolated test-database guard passed. HTTP and tests use the same explicit environment.\n";
$serverLog = fopen($prefix.'-server.log', 'xb');
$outputLog = fopen($prefix.'-output.log', 'xb');
if ($serverLog === false || $outputLog === false) {
    if (is_resource($serverLog)) {
        fclose($serverLog);
    }
    if (is_resource($outputLog)) {
        fclose($outputLog);
    }
    throw new RuntimeException('Cannot create private browser run logs.');
}
$server = CrmBrowserProcess::start(['-S', '127.0.0.1:'.$port, '-t', $root.'/backend/public', $root.'/scripts/browser-router.php'], $root.'/backend/public', $environment, $storage.'/process-server', static function (string $type, string $buffer) use ($serverLog): void {
    fwrite($serverLog, $buffer);
});
$tests = null;
try {
    $ready = false;
    for ($attempt = 0; $attempt < 100; $attempt++) {
        if (! $server->isRunning()) {
            throw new RuntimeException('Browser HTTP server exited; inspect the server log.');
        }
        $context = stream_context_create(['http' => ['timeout' => 0.2, 'ignore_errors' => true]]);
        $response = @file_get_contents($environment['APP_URL'].'/api/v1/health', false, $context);
        if (is_string($response) && str_contains($response, 'ok')) {
            $ready = true;
            break;
        }
        usleep(100000);
    }
    if (! $ready) {
        throw new RuntimeException('Browser HTTP readiness timed out; inspect the server log.');
    }
    $tests = CrmBrowserProcess::start(['vendor/bin/phpunit', '--configuration=phpunit.dusk.xml', ...$selection, '--log-junit='.$prefix.'-junit.xml'], $root.'/backend', $environment, $storage.'/process-tests', static function (string $type, string $buffer) use ($outputLog): void {
        fwrite($outputLog, $buffer);
        fwrite($type === Process::ERR ? STDERR : STDOUT, $buffer);
    }, timeout: 3600);
    // Poll both children, draining the server pipe even while PHPUnit is quiet.
    while ($tests->isRunning()) {
        $tests->checkTimeout();
        if (! $server->isRunning()) {
            throw new RuntimeException('Browser HTTP server exited during tests.');
        }
        usleep(100000);
    }
    $exit = $tests->exitCode() ?? 1;
} finally {
    try {
        $tests?->stop();
    } finally {
        $server->stop();
        fclose($serverLog);
        fclose($outputLog);
    }
}
exit($exit);
