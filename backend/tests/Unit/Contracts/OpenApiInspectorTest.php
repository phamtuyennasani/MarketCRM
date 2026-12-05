<?php

declare(strict_types=1);

namespace Tests\Unit\Contracts;

use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Yaml\Yaml;

final class OpenApiInspectorTest extends TestCase
{
    private string $directory;

    private Closure $inspect;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/marketcrm-contract-test-'.bin2hex(random_bytes(12));
        mkdir($this->directory, 0700);
        $this->inspect = require dirname(__DIR__, 4).'/scripts/check-openapi.php';
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory.'/*') as $file) {
            unlink($file);
        }
        rmdir($this->directory);
    }

    #[DataProvider('invalidPayloads')]
    public function test_generic_or_missing_json_payloads_are_rejected_even_through_wrapper_references(array $document): void
    {
        $file = $this->write('office-openapi.yaml', $document);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('needs a concrete schema');
        ($this->inspect)($file);
    }

    public static function invalidPayloads(): array
    {
        $opaque = ['type' => 'object'];
        $content = static fn (array $schema): array => ['content' => ['application/json' => ['schema' => $schema]]];
        $base = self::document();
        $request = $base;
        $request['paths']['/example']['post']['requestBody'] = ['$ref' => '#/components/requestBodies/Body'];
        $request['components']['requestBodies']['Body'] = $content($opaque);
        $response = $base;
        $response['paths']['/example']['post']['responses']['200'] = ['$ref' => '#/components/responses/Reply'];
        $response['components']['responses']['Reply'] = $content($opaque);
        $missing = $base;
        $missing['paths']['/example']['post']['requestBody'] = ['content' => ['application/json' => []]];
        $missingResponse = $base;
        $missingResponse['paths']['/example']['post']['responses']['200'] = ['content' => ['application/json' => []]];
        $envelope = $base;
        $envelope['paths']['/example']['post']['responses']['200'] = $content(['type' => 'object', 'properties' => ['data' => $opaque]]);

        return ['request wrapper' => [$request], 'response wrapper' => [$response], 'missing request schema' => [$missing],
            'missing response schema' => [$missingResponse], 'opaque data envelope' => [$envelope]];
    }

    #[DataProvider('unsafeReferences')]
    public function test_remote_outside_directory_and_missing_pointer_references_are_rejected(string $reference): void
    {
        $document = self::document();
        $document['paths']['/example']['post']['requestBody'] = ['$ref' => $reference];
        $file = $this->write('office-openapi.yaml', $document);
        $this->expectException(RuntimeException::class);
        ($this->inspect)($file);
    }

    public static function unsafeReferences(): array
    {
        return [['https://example.invalid/api.yaml#/Body'], ['../openapi.yaml#/Body'], ['#/components/missing']];
    }

    public function test_adjacent_shared_schema_and_required_only_composition_constraints_remain_valid(): void
    {
        $this->write('openapi.yaml', ['components' => ['schemas' => ['Input' => [
            'type' => 'object', 'properties' => ['site_id' => ['type' => 'string']],
            'allOf' => [['if' => ['required' => ['site_id']], 'then' => ['required' => ['site_id']]]],
        ]]]]);
        $document = self::document();
        $document['paths']['/example']['post']['requestBody'] = ['content' => ['application/json' => [
            'schema' => ['$ref' => './openapi.yaml#/components/schemas/Input'],
        ]]];
        $result = ($this->inspect)($this->write('office-openapi.yaml', $document));
        $this->assertSame(['POST /example'], $result['operations']);
        $this->assertSame(1, $result['references']);
    }

    private static function document(): array
    {
        return ['openapi' => '3.1.0', 'info' => ['version' => 'test'], 'paths' => ['/example' => ['post' => [
            'operationId' => 'example', 'responses' => ['200' => ['content' => ['application/json' => ['schema' => [
                'type' => 'object', 'additionalProperties' => false,
            ]]]]],
        ]]]];
    }

    private function write(string $name, array $document): string
    {
        $file = $this->directory.'/'.$name;
        file_put_contents($file, Yaml::dump($document, 20));

        return $file;
    }
}
