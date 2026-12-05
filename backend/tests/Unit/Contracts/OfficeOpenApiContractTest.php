<?php

declare(strict_types=1);

namespace Tests\Unit\Contracts;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Parser;
use Symfony\Component\Yaml\Yaml;

final class OfficeOpenApiContractTest extends TestCase
{
    private array $office;

    private array $mobile;

    protected function setUp(): void
    {
        parent::setUp();
        $parser = new Parser(maxAliasesForCollections: 4096);
        $this->office = $parser->parseFile($this->root().'/docs/office-openapi.yaml');
        $this->mobile = $parser->parseFile($this->root().'/docs/openapi.yaml');
    }

    public function test_generated_contract_is_reproducible_and_covers_only_the_office_surface(): void
    {
        require_once $this->root().'/scripts/sync-office-openapi.php';
        $generated = \officeOpenApiDocument($this->office, $this->mobile);
        $yaml = Yaml::dump($generated, 40, 2, Yaml::DUMP_MULTI_LINE_LITERAL_BLOCK | Yaml::DUMP_EMPTY_ARRAY_AS_SEQUENCE | Yaml::DUMP_OBJECT_AS_MAP);
        $this->assertSame(file_get_contents($this->root().'/docs/office-openapi.yaml'), $yaml);
        $operations = 0;
        foreach ($this->office['paths'] as $path => $methods) {
            foreach ($methods as $method => $operation) {
                $operations++;
                $this->assertStringStartsWith('office.', $operation['x-laravel-route-name']);
                $this->assertNotContains('auth.device', $operation['x-laravel-middleware']);
                foreach ($operation['parameters'] ?? [] as $parameter) {
                    $resolved = $this->resolve($parameter);
                    $this->assertNotSame('x-device-id', strtolower($resolved['name'] ?? ''), $method.' '.$path);
                }
            }
        }
        $this->assertSame(177, $operations);
        $this->assertArrayNotHasKey('/shifts/{shift}/close', $this->office['paths']);
        $this->assertArrayNotHasKey('post', $this->office['paths']['/cash-sources']);
    }

    public function test_every_request_and_success_payload_has_an_explicit_contract(): void
    {
        $this->assertArrayNotHasKey('GenericJsonResponse', $this->office['components']['schemas']);
        foreach ($this->office['paths'] as $path => $methods) {
            foreach ($methods as $method => $operation) {
                foreach ($operation['requestBody']['content'] ?? [] as $media => $content) {
                    $this->assertConcrete($content['schema'], $method.' '.$path.' request '.$media);
                }
                foreach ($operation['responses'] as $status => $response) {
                    if ((int) $status < 200 || (int) $status >= 300) {
                        continue;
                    }
                    $response = $this->resolve($response);
                    foreach ($response['content'] ?? [] as $media => $content) {
                        $this->assertConcrete($content['schema'], $method.' '.$path.' '.$status.' '.$media);
                    }
                }
            }
        }
    }

    public function test_cookie_login_and_password_contract_do_not_inherit_mobile_tokens_or_device_input(): void
    {
        $login = $this->request('post', '/auth/login');
        $this->assertSame(['username', 'password'], $login['required']);
        $this->assertSame(['username', 'password', 'remember'], array_keys($login['properties']));
        $this->assertSame(['xsrfHeader'], array_keys($this->office['paths']['/auth/login']['post']['security'][0]));
        $session = $this->response('post', '/auth/login');
        $this->assertSame(['user', 'sites', 'permissions', 'server_time'], $session['required']);
        $this->assertSame($session, $this->response('get', '/auth/me'));
        $this->assertArrayNotHasKey('token', $session['properties']);
        $this->assertSame(['current_password', 'password', 'password_confirmation'], $this->request('put', '/auth/password')['required']);
        $security = $this->office['components']['securitySchemes'];
        $this->assertSame('cookie', $security['sanctumSpaCookie']['in']);
        $this->assertSame('X-XSRF-TOKEN', $security['xsrfHeader']['name']);
    }

    public function test_lot_detail_requires_site_while_inventory_lists_aggregate_and_identity_sites_are_paginated(): void
    {
        foreach (['/lots/{lot}', '/lots/{lot}/costs', '/lots/{lot}/sale-prices', '/customers/{customer}/opening-receivable'] as $path) {
            $this->assertTrue($this->queryParameter($path, 'site_id')['required'], $path);
        }
        foreach (['/inventory/products', '/inventory/balances', '/inventory/movements', '/lot-costs', '/stock-adjustments'] as $path) {
            $this->assertFalse($this->queryParameter($path, 'site_id')['required'], $path);
        }
        foreach (['/sales', '/returns', '/purchase-plans', '/goods-receipts', '/customer-accounts', '/inventory/balances', '/transfers'] as $path) {
            $filters = $this->response('get', $path)['properties']['filters'];
            $this->assertSame(['site_ids'], $filters['required']);
            $this->assertSame('array', $filters['properties']['site_ids']['type']);
            $this->assertSame('null', $filters['properties']['site_id']['anyOf'][1]['type']);
        }
        $sites = $this->response('get', '/sites');
        $this->assertSame(['data', 'pagination', 'filters', 'as_of'], $sites['required']);
        $this->assertSame('array', $sites['properties']['data']['type']);
        $site = $this->resolve($sites['properties']['data']['items']);
        $this->assertArrayHasKey('users_count', $site['properties']);
        $this->assertArrayHasKey('version', $site['properties']);
    }

    public function test_office_receipts_and_adjustments_document_the_actual_management_inputs(): void
    {
        foreach (['/goods-receipts/direct', '/purchase-plans/{plan}/receive'] as $path) {
            $request = $this->request('post', $path);
            $this->assertFalse($request['additionalProperties']);
            $this->assertArrayNotHasKey('expected_shift_id', $request['properties']);
            $this->assertArrayNotHasKey('attachment_ids', $request['properties']);
            $this->assertContains('site_id', $request['required']);
            $result = $this->response('post', $path);
            $this->assertSame('OFFICE', $result['properties']['receipt_channel']['const']);
            $this->assertSame('null', $result['properties']['shift_id']['type']);
        }
        $this->assertContains('supplier_id', $this->request('post', '/goods-receipts/direct')['required']);
        $this->assertContains('version', $this->request('post', '/purchase-plans/{plan}/receive')['required']);
        $line = $this->request('post', '/stock-adjustments')['properties']['lines']['items'];
        $this->assertSame(['lot_id', 'expected_qty_before', 'expected_balance_version'], $line['required']);
        $this->assertSame(0, $line['properties']['expected_balance_version']['minimum']);
        $this->assertCount(2, $line['oneOf']);
        $balances = $this->resolve($this->mobile['components']['schemas']['LotDetail']['properties']['balances']['items']);
        $this->assertArrayHasKey('balance_version', $balances['properties']);
    }

    public function test_identity_updates_require_versions_and_staff_site_assignment_is_explicit(): void
    {
        foreach (['/sites/{site}', '/users/{user}', '/roles/{role}'] as $path) {
            $request = $this->request('put', $path);
            $this->assertContains('version', $request['required']);
            $this->assertFalse($request['additionalProperties']);
        }
        $user = $this->request('post', '/users');
        $this->assertContains('password', $user['required']);
        $this->assertSame([['required' => ['site_ids']], ['required' => ['site_id']]], $user['anyOf']);
        $detail = $this->resolve($this->response('get', '/users/{user}')['properties']['data']);
        $this->assertArrayHasKey('single_site_required', $detail['properties']);
        $this->assertArrayHasKey('site_assignment_history', $detail['properties']);
    }

    private function request(string $method, string $path): array
    {
        return $this->resolve($this->office['paths'][$path][$method]['requestBody']['content']['application/json']['schema']);
    }

    private function response(string $method, string $path): array
    {
        return $this->resolve($this->office['paths'][$path][$method]['responses'][200]['content']['application/json']['schema']);
    }

    private function queryParameter(string $path, string $name): array
    {
        foreach ($this->office['paths'][$path]['get']['parameters'] ?? [] as $parameter) {
            $parameter = $this->resolve($parameter);
            if (($parameter['in'] ?? '') === 'query' && $parameter['name'] === $name) {
                return $parameter;
            }
        }
        $this->fail('Missing '.$name.' query parameter at '.$path);
    }

    private function assertConcrete(array $schema, string $context): void
    {
        $schema = $this->resolve($schema);
        if (($schema['type'] ?? null) === 'object') {
            $this->assertTrue(! empty($schema['properties']) || ($schema['additionalProperties'] ?? null) === false, $context);
        } elseif (($schema['type'] ?? null) === 'array') {
            $this->assertConcrete($schema['items'], $context.'[]');
        } elseif (isset($schema['allOf'])) {
            $this->assertNotEmpty($schema['allOf'], $context);
            foreach ($schema['allOf'] as $part) {
                $this->assertConcrete($part, $context);
            }
        } elseif (isset($schema['oneOf']) || isset($schema['anyOf'])) {
            foreach ($schema['oneOf'] ?? $schema['anyOf'] as $part) {
                $this->assertConcrete($part, $context);
            }
        } else {
            $this->assertTrue(isset($schema['type']) || isset($schema['enum']) || isset($schema['const']), $context);
        }
    }

    private function resolve(array $schema): array
    {
        $seen = [];
        $source = $this->office;
        while (isset($schema['$ref'])) {
            $ref = $schema['$ref'];
            $this->assertArrayNotHasKey($ref, $seen, 'Reference cycle');
            $seen[$ref] = true;
            if (str_starts_with($ref, './openapi.yaml#')) {
                $source = $this->mobile;
                $ref = substr($ref, strlen('./openapi.yaml'));
            }
            $this->assertStringStartsWith('#/', $ref);
            $schema = $source;
            foreach (explode('/', substr($ref, 2)) as $segment) {
                $segment = str_replace(['~1', '~0'], ['/', '~'], $segment);
                $this->assertArrayHasKey($segment, $schema, $ref);
                $schema = $schema[$segment];
            }
        }

        if ($source === $this->mobile) {
            $externalize = function (array $value) use (&$externalize): array {
                foreach ($value as $key => $item) {
                    if ($key === '$ref' && is_string($item) && str_starts_with($item, '#/')) {
                        $value[$key] = './openapi.yaml'.$item;
                    } elseif (is_array($item)) {
                        $value[$key] = $externalize($item);
                    }
                }

                return $value;
            };
            $schema = $externalize($schema);
        }

        return $schema;
    }

    private function root(): string
    {
        return dirname(__DIR__, 4);
    }
}
