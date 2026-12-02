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
        $operations[] = strtoupper($method).' '.$path;
    }
}

$process = new Process([PHP_BINARY, 'artisan', 'route:list', '--path=api/v1', '--json'], $root.'/backend', timeout: 60);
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
$missing = array_values(array_diff($registered, $operations));
$extra = array_values(array_diff($operations, $registered));
if ($missing !== [] || $extra !== []) {
    fwrite(STDERR, json_encode(['undocumented_routes' => $missing, 'unregistered_operations' => $extra], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL);
    exit(1);
}

echo json_encode([
    'result' => 'passed',
    'checks' => ['yaml_parse', 'local_references', 'unique_operation_ids', 'exact_api_route_coverage'],
    'scope' => 'Structural and route checks; does not replace a full OpenAPI specification validator.',
    'version' => $document['info']['version'],
    'source_sha256' => hash_file('sha256', $root.'/docs/openapi.yaml'),
    'paths' => count($document['paths']),
    'operations' => count($operations),
    'schemas' => count($document['components']['schemas'] ?? []),
    'references' => $referenceCount,
    'registered_api_operations' => count($registered),
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL;
