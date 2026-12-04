<?php

declare(strict_types=1);

use Symfony\Component\Process\Process;
use Symfony\Component\Yaml\Parser;

require dirname(__DIR__).'/backend/vendor/autoload.php';

$root = dirname(__DIR__);
$specs = [
    ['name' => 'mobile_v1', 'file' => $root.'/docs/openapi.yaml', 'prefix' => 'api/v1/'],
    ['name' => 'office_v1', 'file' => $root.'/docs/office-openapi.yaml', 'prefix' => 'api/office/v1/'],
];

$inspectSpec = static function (string $file): array {
    // The repository contract shares schema fragments through more than 128 aliases.
    // Keep a finite limit while allowing this trusted local document to expand.
    $document = (new Parser(maxAliasesForCollections: 4096))->parseFile($file);
    if (! is_array($document) || ! isset($document['openapi'], $document['info']['version'], $document['paths'])) {
        throw new RuntimeException('OpenAPI header or paths are missing in '.$file);
    }

    $referenceCount = 0;
    $checkReferences = function (mixed $node) use (&$checkReferences, &$referenceCount, $document, $file): void {
        if (! is_array($node)) {
            return;
        }
        foreach ($node as $key => $value) {
            if ($key === '$ref') {
                if (! is_string($value) || ! str_starts_with($value, '#/')) {
                    throw new RuntimeException('Only local OpenAPI references are supported by this check: '.$file);
                }
                $target = $document;
                foreach (explode('/', substr($value, 2)) as $segment) {
                    $segment = str_replace(['~1', '~0'], ['/', '~'], rawurldecode($segment));
                    if (! is_array($target) || ! array_key_exists($segment, $target)) {
                        throw new RuntimeException('Unresolved OpenAPI reference in '.$file.': '.$value);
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
    foreach ($document['paths'] as $path => $entry) {
        foreach ($entry as $method => $operation) {
            if (! in_array($method, $methods, true)) {
                continue;
            }
            $id = $operation['operationId'] ?? null;
            if (! is_string($id) || $id === '' || isset($operationIds[$id])) {
                throw new RuntimeException('Missing or duplicate operationId at '.strtoupper($method).' '.$path.' in '.$file);
            }
            $operationIds[$id] = true;
            $operations[] = strtoupper($method).' '.$path;
        }
    }

    return [
        'version' => $document['info']['version'],
        'source_sha256' => hash_file('sha256', $file),
        'paths' => count($document['paths']),
        'operations' => $operations,
        'schemas' => count($document['components']['schemas'] ?? []),
        'references' => $referenceCount,
    ];
};

$parsedSpecs = [];
foreach ($specs as $spec) {
    $parsedSpecs[$spec['name']] = $inspectSpec($spec['file']);
}

// Route inspection boots the application with private caches and database connectors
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
$exit = $kernel->call('route:list', ['--path' => 'api/', '--json' => true]);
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
    $private = $temporaryRoot.'/application';
    foreach (['cache', 'storage/logs', 'storage/framework/views', 'storage/framework/cache/data', 'storage/framework/sessions'] as $path) {
        if (! mkdir($private.'/'.$path, 0700, true) && ! is_dir($private.'/'.$path)) {
            throw new RuntimeException('Cannot prepare isolated route inspection paths.');
        }
    }
    $environment = ['APP_ENV' => 'testing', 'APP_URL' => 'http://127.0.0.1', 'APP_KEY' => 'base64:'.base64_encode(str_repeat("\0", 32)), 'CRM_PAYMENTS_ENABLED' => 'false', 'DB_CONNECTION' => 'mysql', 'DB_HOST' => '127.0.0.1',
        'DB_PORT' => '1', 'DB_DATABASE' => 'openapi_offline', 'DB_USERNAME' => 'offline', 'DB_PASSWORD' => '', 'DB_URL' => '', 'DB_SOCKET' => '',
        'LARAVEL_STORAGE_PATH' => $private.'/storage', 'VIEW_COMPILED_PATH' => $private.'/storage/framework/views',
        'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'log'];
    foreach (['CONFIG' => 'config', 'PACKAGES' => 'packages', 'SERVICES' => 'services', 'EVENTS' => 'events', 'ROUTES' => 'routes'] as $name => $file) {
        $environment['APP_'.$name.'_CACHE'] = $private.'/cache/'.$file.'.php';
    }
    $process = new Process([PHP_BINARY, '-r', $routeBootstrap, $root], $root.'/backend', $environment, timeout: 60);
    $process->mustRun();
    $routes = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    $failures = [];
    foreach ($specs as $spec) {
        $registered = [];
        foreach ($routes as $route) {
            if (! str_starts_with($route['uri'], $spec['prefix'])) {
                continue;
            }
            foreach (explode('|', $route['method']) as $method) {
                if ($method !== 'HEAD') {
                    $registered[] = $method.' /'.substr($route['uri'], strlen($spec['prefix']));
                }
            }
        }
        $documented = $parsedSpecs[$spec['name']]['operations'];
        $missing = array_values(array_diff($registered, $documented));
        $extra = array_values(array_diff($documented, $registered));
        if ($missing !== [] || $extra !== []) {
            $failures[$spec['name']] = ['undocumented_routes' => $missing, 'unregistered_operations' => $extra];
        }
        $coverage[$spec['name']] = [
            'version' => $parsedSpecs[$spec['name']]['version'],
            'source_sha256' => $parsedSpecs[$spec['name']]['source_sha256'],
            'paths' => $parsedSpecs[$spec['name']]['paths'],
            'operations' => count($documented),
            'schemas' => $parsedSpecs[$spec['name']]['schemas'],
            'references' => $parsedSpecs[$spec['name']]['references'],
            'registered_api_operations' => count($registered),
            'database_access' => 'blocked',
        ];
    }
    if ($failures !== []) {
        $coverageFailure = $failures;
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
    'checks' => ['yaml_parse', 'local_references', 'unique_operation_ids', 'exact_api_route_coverage', 'offline_route_bootstrap'],
    'scope' => 'Structural and route checks for both /api/v1 (Flutter) and /api/office/v1 (CRM Vue SPA).',
    'version' => $coverage['mobile_v1']['version'],
    'specs' => $coverage,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL;
