<?php

namespace Tests\Unit\Backup;

use App\Support\Backup\BackupFailure;
use App\Support\Backup\BackupJsonSchema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class BackupJsonSchemaTest extends TestCase
{
    public function test_versioned_config_example_is_accepted_by_the_same_validator_used_before_cli_io(): void
    {
        $root = dirname(__DIR__, 4);
        BackupJsonSchema::validate(file_get_contents($root.'/scripts/backup/config.example.json'), $root.'/scripts/backup/schema/config.schema.json', 'BR01', 2);
        $this->addToAssertionCount(1);
    }

    public function test_legacy_complete_schema_tag_is_optional_format_compatibility(): void
    {
        $root = dirname(__DIR__, 4);
        $config = json_decode(file_get_contents($root.'/scripts/backup/config.example.json'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertArrayNotHasKey('profile', $config);
        $config['profile'] = 'full';
        BackupJsonSchema::validate(json_encode($config, JSON_THROW_ON_ERROR), $root.'/scripts/backup/schema/config.schema.json', 'BR01', 2);
        $this->addToAssertionCount(1);
    }

    #[DataProvider('invalidConfigs')]
    public function test_strict_config_schema_rejects_unknown_fields_guard_bypasses_and_incomplete_proof(array $changes): void
    {
        $root = dirname(__DIR__, 4);
        $config = json_decode(file_get_contents($root.'/scripts/backup/config.example.json'), true, flags: JSON_THROW_ON_ERROR);
        foreach ($changes as $path => $value) {
            $parts = explode('.', $path);
            $cursor = &$config;
            foreach ($parts as $part) {
                $cursor = &$cursor[$part];
            }
            $cursor = $value;
            unset($cursor);
        }
        $this->expectException(BackupFailure::class);
        BackupJsonSchema::validate(json_encode($config, JSON_THROW_ON_ERROR), $root.'/scripts/backup/schema/config.schema.json', 'BR01', 2);
    }

    public static function invalidConfigs(): array
    {
        return [
            'partial schema is no longer supported' => [['profile' => 'core']],
            'unsupported profile' => [['profile' => 'production']],
            'unknown top-level credential' => [['password' => 'not-a-real-secret']],
            'unknown nested runtime flag' => [['runtime.force' => true]],
            'database port zero' => [['target.database.port' => 0]],
            'database port overflow' => [['target.database.port' => 65536]],
            'external database host' => [['target.database.host' => 'db.example.test']],
            'empty target guard disabled' => [['guards.require_empty_target' => false]],
            'symlink guard disabled' => [['guards.require_no_symlinks' => false]],
            'incomplete attachment purposes' => [['proof.require_attachment_purposes' => ['PRODUCT_IMAGE']]],
            'external restore network' => [['services.restore_network' => 'public']],
            'push enabled' => [['services.push_gateway' => 'fcm']],
            'fixture actors optional' => [['proof.require_two_actors' => false]],
        ];
    }

    public function test_secret_schema_preserves_current_and_ordered_previous_keys_without_accepting_extra_secrets(): void
    {
        $root = dirname(__DIR__, 4);
        $keys = ['format_version' => 1, 'key_bundle_id' => '11111111-1111-4111-8111-111111111111', 'backup_id' => '22222222-2222-4222-8222-222222222222',
            'cipher' => 'AES-256-CBC', 'app_key' => 'base64:'.base64_encode(random_bytes(32)), 'app_previous_keys' => ['base64:'.base64_encode(random_bytes(32))]];
        BackupJsonSchema::validate(json_encode($keys, JSON_THROW_ON_ERROR), $root.'/scripts/backup/schema/secrets.schema.json', 'BR05');
        $this->addToAssertionCount(1);
        $this->expectException(BackupFailure::class);
        BackupJsonSchema::validate(json_encode([...$keys, 'database_password' => 'not-a-real-secret'], JSON_THROW_ON_ERROR), $root.'/scripts/backup/schema/secrets.schema.json', 'BR05');
    }

    public function test_empty_object_and_empty_array_remain_distinct_when_validating_private_json(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'crm-schema-');
        file_put_contents($path, '{"type":"object","additionalProperties":false}');
        try {
            BackupJsonSchema::validate('{}', $path);
            $this->addToAssertionCount(1);
            $this->expectException(BackupFailure::class);
            BackupJsonSchema::validate('[]', $path);
        } finally {
            unlink($path);
        }
    }

    public function test_unimplemented_schema_assertions_fail_closed_instead_of_being_silently_ignored(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'crm-schema-');
        file_put_contents($path, '{"type":"object","unevaluatedProperties":false}');
        try {
            $this->expectException(BackupFailure::class);
            BackupJsonSchema::validate('{}', $path);
        } finally {
            unlink($path);
        }
    }

    #[DataProvider('invalidInstants')]
    public function test_datetime_format_rejects_calendar_overflow_and_out_of_range_offsets(string $instant): void
    {
        $path = tempnam(sys_get_temp_dir(), 'crm-schema-');
        file_put_contents($path, '{"type":"string","format":"date-time"}');
        try {
            BackupJsonSchema::validate('"2026-02-28T10:00:00.123456Z"', $path);
            $this->addToAssertionCount(1);
            $this->expectException(BackupFailure::class);
            BackupJsonSchema::validate(json_encode($instant, JSON_THROW_ON_ERROR), $path);
        } finally {
            unlink($path);
        }
    }

    public static function invalidInstants(): array
    {
        return [
            'nonexistent calendar day' => ['2026-02-30T10:00:00Z'],
            'non-leap year' => ['2026-02-29T10:00:00Z'],
            'offset hour overflow' => ['2026-02-28T10:00:00+25:00'],
            'offset minute overflow' => ['2026-02-28T10:00:00+07:60'],
            'clock hour overflow' => ['2026-02-28T24:00:00Z'],
        ];
    }

    public function test_every_published_pattern_including_pattern_properties_and_property_names_compiles_in_the_runtime_engine(): void
    {
        $root = dirname(__DIR__, 4);
        $pattern = new ReflectionMethod(BackupJsonSchema::class, 'pattern');
        $found = [];
        $walk = function (array $node, string $path) use (&$walk, &$found, $pattern): void {
            if (isset($node['pattern'])) {
                $this->assertIsBool($pattern->invoke(null, $node['pattern'], ''), $path.'/pattern');
                $found[] = $path.'/pattern';
            }
            foreach ($node['patternProperties'] ?? [] as $regex => $definition) {
                $this->assertIsBool($pattern->invoke(null, $regex, ''), $path.'/patternProperties');
                $found[] = $path.'/patternProperties';
            }
            foreach ($node as $key => $child) {
                if (is_array($child)) {
                    $walk($child, $path.'/'.$key);
                }
            }
        };
        foreach (['config', 'manifest', 'secrets'] as $name) {
            $schema = json_decode(file_get_contents($root.'/scripts/backup/schema/'.$name.'.schema.json'), true, flags: JSON_THROW_ON_ERROR);
            $walk($schema, $name);
        }
        $this->assertContains('manifest/properties/tables/propertyNames/pattern', $found);
        $this->assertContains('manifest/$defs/relativePath/pattern', $found);
        foreach (['config', 'manifest', 'secrets'] as $name) {
            $this->assertNotEmpty(array_filter($found, static fn (string $path): bool => str_starts_with($path, $name.'/')));
        }
    }

    public function test_pattern_properties_uses_the_same_compiled_pattern_matcher_and_rejects_unmatched_names(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'crm-schema-');
        file_put_contents($path, '{"type":"object","patternProperties":{"^[a-z][a-z0-9_]*$":{"type":"integer"}},"additionalProperties":false}');
        try {
            BackupJsonSchema::validate('{"table_count":88}', $path);
            $this->addToAssertionCount(1);
            $this->expectException(BackupFailure::class);
            BackupJsonSchema::validate('{"../private":88}', $path);
        } finally {
            unlink($path);
        }
    }

    public function test_invalid_schema_regex_fails_with_a_constant_safe_error_instead_of_a_raw_warning(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'crm-schema-');
        file_put_contents($path, '{"type":"string","pattern":"[private-pattern"}');
        try {
            BackupJsonSchema::validate('"private-value"', $path);
            $this->fail('An invalid schema expression must fail closed.');
        } catch (BackupFailure $error) {
            $this->assertSame('BR13', $error->checkId);
            $this->assertSame(2, $error->exitCode);
            $this->assertSame('Backup schema contains an invalid regular expression.', $error->getMessage());
        } finally {
            unlink($path);
        }
    }

    #[DataProvider('validRelativePaths')]
    public function test_full_published_manifest_accepts_relative_paths_uuid_v7_application_ids_and_metadata_scalar_values(string $relativePath): void
    {
        $manifest = $this->minimalManifest();
        $manifest['files'][0]['relative_path'] = $relativePath;
        $this->validateManifest($manifest);
        $this->addToAssertionCount(1);
    }

    public static function validRelativePaths(): array
    {
        return [['attachments/2026/12/photo.jpg'], ['attachments/Ảnh rau củ.png'], ['files/photo (1)~draft.jpg']];
    }

    #[DataProvider('invalidManifestValues')]
    public function test_full_published_manifest_rejects_traversal_controls_invalid_ids_and_non_scalar_metadata(string $field, mixed $value): void
    {
        $manifest = $this->minimalManifest();
        if ($field === 'relative_path') {
            $manifest['files'][0]['relative_path'] = $value;
        } elseif ($field === 'attachment_id') {
            $manifest['files'][0]['attachment_id'] = $value;
        } elseif ($field === 'metadata') {
            $manifest['constraints']['checks'][0]['CHECK_CLAUSE'] = $value;
        } else {
            $manifest[$field] = $value;
        }
        $this->expectException(BackupFailure::class);
        $this->validateManifest($manifest);
    }

    public static function invalidManifestValues(): array
    {
        return [
            'leading slash' => ['relative_path', '/secret.jpg'],
            'parent traversal' => ['relative_path', 'attachments/../secret.jpg'],
            'current traversal' => ['relative_path', './photo.jpg'],
            'trailing parent traversal' => ['relative_path', 'attachments/..'],
            'Windows separator' => ['relative_path', 'attachments\\photo.jpg'],
            'Windows drive' => ['relative_path', 'C:/secret.jpg'],
            'duplicate separator' => ['relative_path', 'attachments//photo.jpg'],
            'NUL control' => ['relative_path', "attachments/\0photo.jpg"],
            'last control character' => ['relative_path', "attachments/\x1fphoto.jpg"],
            'line feed' => ['relative_path', "attachments/\nphoto.jpg"],
            'empty path' => ['relative_path', ''],
            'invalid application UUID' => ['attachment_id', 'not-a-uuid'],
            'backup id remains UUID v4' => ['backup_id', '019b1c3d-1234-7abc-8def-123456789abc'],
            'nested metadata object' => ['metadata', (object) ['value' => 'not scalar']],
            'nested metadata array' => ['metadata', ['not scalar']],
        ];
    }

    private function validateManifest(array $manifest): void
    {
        BackupJsonSchema::validate(json_encode($manifest, JSON_THROW_ON_ERROR), dirname(__DIR__, 4).'/scripts/backup/schema/manifest.schema.json');
    }

    private function minimalManifest(): array
    {
        $uuid = '11111111-1111-4111-8111-111111111111';
        $applicationUuid = '019b1c3d-1234-7abc-8def-123456789abc';
        $hash = str_repeat('a', 64);
        $time = '2026-12-03T01:02:03.123456Z';
        $services = ['owner_id' => $uuid, 'admission_closed' => true, 'processes' => []];

        return [
            'format_version' => 1, 'backup_id' => $uuid, 'status' => 'READY',
            'created_at' => $time, 'quiesced_at' => $time, 'snapshot_at' => $time, 'completed_at' => $time,
            'source' => ['schema' => 'marketcrm_b12_source_test', 'server_version' => '9.6.0', 'host_identity' => $uuid,
                'engine' => 'InnoDB', 'schema_profile' => 'full', 'session_isolation' => 'REPEATABLE-READ', 'time_zone' => '+00:00',
                'sql_mode' => 'STRICT_TRANS_TABLES', 'charset' => 'utf8mb4', 'collation' => 'utf8mb4_0900_ai_ci', 'innodb_native_foreign_keys' => true],
            'application' => ['git_revision' => str_repeat('b', 40), 'dirty_diff_sha256' => null, 'source_bundle_sha256' => $hash,
                'source_bundle_bytes' => 100, 'source_fingerprint_sha256' => $hash, 'composer_lock_sha256' => $hash,
                'package_lock_sha256' => $hash, 'php_version' => '8.4.27', 'migrations' => [['id' => 1, 'migration' => 'create_users', 'batch' => '1']]],
            'sql' => ['relative_path' => 'database.sql', 'bytes' => 10, 'sha256' => $hash, 'client_version' => '9.6.0',
                'server_version' => '9.6.0', 'options' => ['--single-transaction'], 'scope_check' => ['status' => 'PASS', 'statements' => 1, 'scanner' => 'mysql-quoted-stream-v1']],
            'canonical_algorithm' => 'typed-base64-columns-sort-row-sha256-v1',
            'tables' => (object) ['users' => ['row_count' => 1, 'schema_sha256' => $hash, 'rows_sha256' => $hash, 'engine' => 'InnoDB']],
            'constraints' => ['table_constraints' => [], 'keys' => [], 'foreign_rules' => [],
                'checks' => [['CHECK_CLAUSE' => 'qty >= 0', 'ordinal' => 1, 'enforced' => true, 'nullable' => null]], 'indexes' => [], 'sha256' => $hash],
            'objects' => ['views' => [], 'triggers' => [], 'routines' => [], 'events' => []],
            'files' => [['relative_path' => 'attachments/photo.jpg', 'attachment_id' => $applicationUuid, 'disk' => 'local',
                'purpose' => 'PRODUCT_IMAGE', 'size' => 7, 'mime_type' => 'image/jpeg', 'sha256' => $hash, 'owner_user_id' => $applicationUuid,
                'site_id' => $applicationUuid, 'bound_source_type' => 'PRODUCT', 'bound_source_id' => $applicationUuid]],
            'file_totals' => ['referenced' => 1, 'count' => 1, 'copied' => 1, 'bytes' => 7, 'missing' => 0, 'extra' => 0],
            'application_keys' => ['key_bundle_id' => $uuid, 'cipher' => 'AES-256-CBC', 'key_count' => 1, 'key_bundle_sha256' => $hash],
            'services' => ['adapter' => 'owned_local_processes', 'before' => $services, 'quiesced_at' => $time, 'locked_table_count' => 1,
                'source_services_resumed' => 'PASS', 'resume' => ['status' => 'PASS', 'resumed_at' => $time, 'after' => $services], 'outage_ms' => 0],
            'verification' => ['checks' => [['id' => 'BR01', 'status' => 'PASS', 'counts' => (object) ['tables' => 1]]],
                'application_restore' => 'NOT_RUN', 'backup_elapsed_ms' => 1],
        ];
    }
}
