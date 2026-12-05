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
    $documents = [realpath($file) => $document];
    $visited = [];
    $directory = realpath(dirname($file));
    $checkReferences = function (mixed $node, string $source) use (&$checkReferences, &$referenceCount, &$documents, &$visited, $directory): void {
        if (! is_array($node)) {
            return;
        }
        foreach ($node as $key => $value) {
            if ($key === '$ref') {
                if (! is_string($value) || ! str_contains($value, '#/')) {
                    throw new RuntimeException('Only local OpenAPI file/pointer references are supported: '.$source);
                }
                [$relative, $pointer] = explode('#', $value, 2);
                // Contracts may share components with the adjacent API spec. Never
                // fetch URLs or follow references outside the checked docs directory.
                $targetFile = $relative === '' ? $source : realpath(dirname($source).'/'.$relative);
                if ($targetFile === false || dirname($targetFile) !== $directory
                    || ($relative !== '' && (str_contains($relative, ':') || ! in_array(basename($targetFile), ['openapi.yaml', 'office-openapi.yaml'], true)))) {
                    throw new RuntimeException('OpenAPI reference leaves the trusted contract directory: '.$value);
                }
                if (! isset($documents[$targetFile])) {
                    $documents[$targetFile] = (new Parser(maxAliasesForCollections: 4096))->parseFile($targetFile);
                }
                $target = $documents[$targetFile];
                foreach (explode('/', substr($pointer, 1)) as $segment) {
                    $segment = str_replace(['~1', '~0'], ['/', '~'], rawurldecode($segment));
                    if (! is_array($target) || ! array_key_exists($segment, $target)) {
                        throw new RuntimeException('Unresolved OpenAPI reference in '.$source.': '.$value);
                    }
                    $target = $target[$segment];
                }
                $referenceCount++;
                $identity = $targetFile.'#'.$pointer;
                if (! isset($visited[$identity])) {
                    $visited[$identity] = true;
                    $checkReferences($target, $targetFile);
                }
            }
            $checkReferences($value, $source);
        }
    };
    $checkReferences($document, (string) realpath($file));

    $resolve = static function (array $node, string $source) use (&$documents): array {
        $seen = [];
        while (isset($node['$ref'])) {
            [$relative, $pointer] = explode('#', $node['$ref'], 2);
            $targetFile = $relative === '' ? $source : (string) realpath(dirname($source).'/'.$relative);
            $identity = $targetFile.'#'.$pointer;
            if (isset($seen[$identity])) {
                throw new RuntimeException('Cyclic OpenAPI wrapper reference: '.$identity);
            }
            $seen[$identity] = true;
            $target = $documents[$targetFile];
            foreach (explode('/', substr($pointer, 1)) as $segment) {
                $target = $target[str_replace(['~1', '~0'], ['/', '~'], rawurldecode($segment))];
            }
            if (! is_array($target)) {
                throw new RuntimeException('OpenAPI wrapper must resolve to an object: '.$identity);
            }
            $node = [...$target, ...array_diff_key($node, ['$ref' => true])];
            $source = $targetFile;
        }

        return [$node, $source];
    };

    $hasPayloadShape = function (array $schema, string $source, array $seen = []) use (&$hasPayloadShape, &$documents): bool {
        if (isset($schema['$ref'])) {
            [$relative, $pointer] = explode('#', $schema['$ref'], 2);
            $targetFile = $relative === '' ? $source : (string) realpath(dirname($source).'/'.$relative);
            $identity = $targetFile.'#'.$pointer;
            if (isset($seen[$identity])) {
                return false;
            }
            $seen[$identity] = true;
            $target = $documents[$targetFile];
            foreach (explode('/', substr($pointer, 1)) as $segment) {
                $target = $target[str_replace(['~1', '~0'], ['/', '~'], rawurldecode($segment))];
            }

            return is_array($target) && $hasPayloadShape($target, $targetFile, $seen);
        }
        // An object can define its payload alongside composition clauses that
        // only constrain required/exclusive fields (valid JSON Schema).
        if (($schema['type'] ?? null) === 'object') {
            if (isset($schema['properties']['data']) && ! $hasPayloadShape($schema['properties']['data'], $source, $seen)) {
                return false;
            }

            return ! empty($schema['properties']) || ($schema['additionalProperties'] ?? null) === false
                || is_array($schema['additionalProperties'] ?? null);
        }
        foreach (['allOf', 'anyOf', 'oneOf'] as $composition) {
            if (isset($schema[$composition])) {
                $shaped = 0;
                foreach ($schema[$composition] as $part) {
                    if ($hasPayloadShape($part, $source, $seen)) {
                        $shaped++;
                    } elseif ($composition !== 'allOf') {
                        return false;
                    }
                }

                return $shaped > 0;
            }
        }
        if (($schema['type'] ?? null) === 'array') {
            return isset($schema['items']) && $hasPayloadShape($schema['items'], $source, $seen);
        }

        return isset($schema['type'], $schema['properties']) || isset($schema['const']) || isset($schema['enum'])
            || in_array($schema['type'] ?? null, ['string', 'integer', 'number', 'boolean', 'null'], true);
    };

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
            if (basename($file) === 'office-openapi.yaml') {
                if (isset($operation['requestBody'])) {
                    [$request, $source] = $resolve($operation['requestBody'], (string) realpath($file));
                    if (isset($request['content']['application/json'])) {
                        $schema = $request['content']['application/json']['schema'] ?? null;
                        if (! is_array($schema) || ! $hasPayloadShape($schema, $source)) {
                            throw new RuntimeException('Office JSON request needs a concrete schema: '.$id);
                        }
                    }
                }
                foreach ($operation['responses'] ?? [] as $status => $response) {
                    if ((int) $status < 200 || (int) $status >= 300) {
                        continue;
                    }
                    [$response, $source] = $resolve($response, (string) realpath($file));
                    if (isset($response['content']['application/json'])) {
                        $schema = $response['content']['application/json']['schema'] ?? null;
                        if (! is_array($schema) || ! $hasPayloadShape($schema, $source)) {
                            throw new RuntimeException('Office JSON response needs a concrete schema: '.$id);
                        }
                    }
                }
            }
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

// Unit tests exercise parsing/reference/payload failures without bootstrapping routes.
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__) {
    return $inspectSpec;
}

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
    'checks' => ['yaml_parse', 'local_references', 'unique_operation_ids', 'office_payload_envelopes', 'exact_api_route_coverage', 'offline_route_bootstrap'],
    'scope' => 'Structural, Office payload envelope and route checks for both APIs; does not validate runtime values against every DTO field.',
    'version' => $coverage['mobile_v1']['version'],
    'specs' => $coverage,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL;
