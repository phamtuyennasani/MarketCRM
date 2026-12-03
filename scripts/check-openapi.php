<?php

declare(strict_types=1);

use Symfony\Component\Process\Process;
use Symfony\Component\Yaml\Parser;

require dirname(__DIR__).'/backend/vendor/autoload.php';

$root = dirname(__DIR__);
// The repository contract shares schema fragments through more than 128 aliases.
// Keep a finite limit while allowing this trusted local document to expand.
$document = (new Parser(maxAliasesForCollections: 4096))->parseFile($root.'/docs/openapi.yaml');
if (! is_array($document) || ! isset($document['openapi'], $document['info']['version'], $document['paths'])) {
    throw new RuntimeException('OpenAPI header or paths are missing.');
}

$referenceCount = 0;
$checkReferences = function (mixed $node) use (&$checkReferences, &$referenceCount, $document): void {
    if (! is_array($node)) {
        return;
    }
    foreach ($node as $key => $value) {
        if ($key === '$ref') {
            if (! is_string($value) || ! str_starts_with($value, '#/')) {
                throw new RuntimeException('Only local OpenAPI references are supported by this check.');
            }
            $target = $document;
            foreach (explode('/', substr($value, 2)) as $segment) {
                $segment = str_replace(['~1', '~0'], ['/', '~'], rawurldecode($segment));
                if (! is_array($target) || ! array_key_exists($segment, $target)) {
                    throw new RuntimeException('Unresolved OpenAPI reference: '.$value);
                }
                $target = $target[$segment];
            }
            $referenceCount++;
        }
        $checkReferences($value);
    }
};
$checkReferences($document);

$methods = ['get', 'put', 'post', 'delete', 'options', 'head', 'patch', 'trace'];
$operations = [];
$operationIds = [];
$operationProfiles = [];
foreach ($document['paths'] as $path => $entry) {
    foreach ($entry as $method => $operation) {
        if (! in_array($method, $methods, true)) {
            continue;
        }
        $id = $operation['operationId'] ?? null;
        if (! is_string($id) || $id === '' || isset($operationIds[$id])) {
            throw new RuntimeException('Missing or duplicate operationId at '.strtoupper($method).' '.$path);
        }
        $operationIds[$id] = true;
        $key = strtoupper($method).' '.$path;
        $profiles = $operation['x-schema-profiles'] ?? ['core', 'full'];
        if (! is_array($profiles) || ! array_is_list($profiles) || $profiles === [] || array_filter($profiles, static fn ($value): bool => ! is_string($value)) !== [] || count($profiles) !== count(array_unique($profiles))
            || array_diff($profiles, ['core', 'full']) !== []) {
            throw new RuntimeException('Invalid schema profile metadata at '.$key);
        }
        $operations[] = $key;
        $operationProfiles[$key] = $profiles;
    }
}

// Route inspection boots each profile with private caches and database connectors
// blocked before providers boot. It cannot fall through to the developer DB.
$routeBootstrap = <<<'PHP'
require $argv[1].'/backend/vendor/autoload.php';
$app = require $argv[1].'/backend/bootstrap/app.php';
$block = static function (Illuminate\Database\DatabaseManager $manager): void {
    if ($manager->getConnections() !== []) {
        throw new RuntimeException('OpenAPI route inspection must not resolve database connections.');
    }
    foreach (['mysql', 'mysql_report', 'mariadb', 'pgsql', 'sqlite', 'sqlsrv'] as $driver) {
        $manager->extend($driver, static function (): never {
            throw new RuntimeException('Database access is blocked during OpenAPI route inspection.');
        });
    }
};
$app->resolving('db', $block);
if ($app->resolved('db')) {
    $block($app->make('db'));
}
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$exit = $kernel->call('route:list', ['--path' => 'api/v1', '--json' => true]);
echo $kernel->output();
exit($exit);
PHP;

$temporaryParent = realpath(sys_get_temp_dir());
if ($temporaryParent === false) {
    throw new RuntimeException('Cannot resolve the route inspection temporary parent.');
}
$temporaryRoot = $temporaryParent.DIRECTORY_SEPARATOR.'marketcrm-openapi-'.bin2hex(random_bytes(12));
if (! mkdir($temporaryRoot, 0700)) {
    throw new RuntimeException('Cannot create isolated route inspection storage.');
}
$removeOwned = function (string $path) use (&$removeOwned, $temporaryRoot): void {
    $resolved = realpath($path);
    $owned = realpath($temporaryRoot);
    if ($resolved === false || $owned === false || is_link($path)) {
        throw new RuntimeException('Refuse route inspection cleanup outside its owned paths.');
    }
    $normalize = static fn (string $value): string => strtolower(str_replace('\\', '/', $value));
    if ($normalize($resolved) !== $normalize($owned) && ! str_starts_with($normalize($resolved), $normalize($owned).'/')) {
        throw new RuntimeException('Refuse route inspection cleanup outside its owned root.');
    }
    if (is_dir($path)) {
        foreach (new DirectoryIterator($path) as $entry) {
            if (! $entry->isDot()) {
                $removeOwned($entry->getPathname());
            }
        }
        if (! rmdir($path)) {
            throw new RuntimeException('Cannot remove route inspection directory.');
        }
    } elseif (! unlink($path)) {
        throw new RuntimeException('Cannot remove route inspection file.');
    }
};
$coverage = [];
$coverageFailure = null;
try {
    foreach (['core', 'full'] as $profile) {
        $private = $temporaryRoot.'/'.$profile;
        foreach (['cache', 'storage/logs', 'storage/framework/views', 'storage/framework/cache/data', 'storage/framework/sessions'] as $path) {
            if (! mkdir($private.'/'.$path, 0700, true) && ! is_dir($private.'/'.$path)) {
                throw new RuntimeException('Cannot prepare isolated route inspection paths.');
            }
        }
        $environment = ['APP_ENV' => 'testing', 'APP_URL' => 'http://127.0.0.1', 'APP_KEY' => 'base64:'.base64_encode(str_repeat("\0", 32)),
            'CRM_SCHEMA_PROFILE' => $profile, 'CRM_PAYMENTS_ENABLED' => 'false', 'DB_CONNECTION' => 'mysql', 'DB_HOST' => '127.0.0.1',
            'DB_PORT' => '1', 'DB_DATABASE' => 'openapi_offline', 'DB_USERNAME' => 'offline', 'DB_PASSWORD' => '', 'DB_URL' => '', 'DB_SOCKET' => '',
            'LARAVEL_STORAGE_PATH' => $private.'/storage', 'VIEW_COMPILED_PATH' => $private.'/storage/framework/views',
            'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'log'];
        foreach (['CONFIG' => 'config', 'PACKAGES' => 'packages', 'SERVICES' => 'services', 'EVENTS' => 'events', 'ROUTES' => 'routes'] as $name => $file) {
            $environment['APP_'.$name.'_CACHE'] = $private.'/cache/'.$file.'.php';
        }
        $process = new Process([PHP_BINARY, '-r', $routeBootstrap, $root], $root.'/backend', $environment, timeout: 60);
        $process->mustRun();
        $routes = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        $registered = [];
        foreach ($routes as $route) {
            if (! str_starts_with($route['uri'], 'api/v1/')) {
                continue;
            }
            foreach (explode('|', $route['method']) as $method) {
                if ($method !== 'HEAD') {
                    $registered[] = $method.' /'.substr($route['uri'], strlen('api/v1/'));
                }
            }
        }
        $documented = array_values(array_filter($operations, static fn (string $key): bool => in_array($profile, $operationProfiles[$key], true)));
        $missing = array_values(array_diff($registered, $documented));
        $extra = array_values(array_diff($documented, $registered));
        if ($missing !== [] || $extra !== []) {
            $coverageFailure = ['profile' => $profile, 'undocumented_routes' => $missing, 'unregistered_operations' => $extra];
            break;
        }
        $coverage[$profile] = ['documented' => count($documented), 'registered' => count($registered), 'database_access' => 'blocked'];
    }
} finally {
    $removeOwned($temporaryRoot);
}
if ($coverageFailure !== null) {
    fwrite(STDERR, json_encode($coverageFailure, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL);
    exit(1);
}

echo json_encode([
    'result' => 'passed',
    'checks' => ['yaml_parse', 'local_references', 'unique_operation_ids', 'schema_profile_metadata', 'exact_api_route_coverage_core_full', 'offline_route_bootstrap'],
    'scope' => 'Structural and route checks; does not replace a full OpenAPI specification validator.',
    'version' => $document['info']['version'],
    'source_sha256' => hash_file('sha256', $root.'/docs/openapi.yaml'),
    'paths' => count($document['paths']),
    'operations' => count($operations),
    'schemas' => count($document['components']['schemas'] ?? []),
    'references' => $referenceCount,
    'registered_api_operations' => $coverage['full']['registered'],
    'profiles' => $coverage,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL;
