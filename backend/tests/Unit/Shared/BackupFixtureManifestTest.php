<?php

declare(strict_types=1);

namespace Tests\Unit\Shared;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Backup\FixtureManifest;
use Tests\Support\Backup\IsolatedApplication;

final class BackupFixtureManifestTest extends TestCase
{
    public function test_fixture_requires_real_nonempty_sources_for_all_six_purposes_and_distinct_actors(): void
    {
        $fixture = $this->fixture();
        self::assertSame($fixture, FixtureManifest::validate($fixture));
        self::assertCount(6, $fixture['attachments']);
        self::assertCount(2, $fixture['actors']);
    }

    #[DataProvider('invalidFixtures')]
    public function test_incomplete_or_unsafe_fixture_is_rejected(string $case): void
    {
        $fixture = $this->fixture();
        match ($case) {
            'same-site' => $fixture['site_ids']['destination'] = $fixture['site_ids']['source'],
            'one-actor' => array_pop($fixture['actors']),
            'purpose-missing' => array_pop($fixture['attachments']),
            'foreign-actor' => $fixture['documents'][0]['denied_actor_id'] = self::id(999),
            'path-traversal' => $fixture['attachments'][0]['path'] = '../private.env',
            'encoded-path' => $fixture['attachments'][0]['api_path'] = '/api/v1/attachments/%2e%2e%2f.env',
            'float-quantity' => $fixture['expected_inventory'][0]['qty'] = 1.001,
            'unrestricted-table' => $fixture['frozen'][0]['table'] = 'users',
            'foreign-operation' => $fixture['replay']['operation'] = 'inventory.adjust',
            'duplicate-recovery' => $fixture['valuation']['request_ids'][] = $fixture['valuation']['request_ids'][0],
            'extra-config' => $fixture['admin_password'] = 'must-not-be-accepted',
        };
        $this->expectException(InvalidArgumentException::class);
        FixtureManifest::validate($fixture);
    }

    public static function invalidFixtures(): iterable
    {
        foreach (['same-site', 'one-actor', 'purpose-missing', 'foreign-actor', 'path-traversal', 'encoded-path', 'float-quantity', 'unrestricted-table', 'foreign-operation', 'duplicate-recovery', 'extra-config'] as $case) {
            yield $case => [$case];
        }
    }

    public function test_source_and_target_environment_identity_cannot_be_reused_for_protected_databases(): void
    {
        $env = ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '3306', 'DB_DATABASE' => 'marketcrm_b12_restore_test',
            'DB_USERNAME' => 'marketcrm_b12_restore', 'QUEUE_CONNECTION' => 'database', 'SESSION_DRIVER' => 'array', 'CACHE_STORE' => 'array',
            'FILESYSTEM_DISK' => 'local', 'MAIL_MAILER' => 'log', 'PUSH_GATEWAY' => 'disabled', 'APP_KEY' => 'fixture-only-no-runtime-key', 'APP_URL' => 'http://127.0.0.1:8002'];
        self::assertSame(['database' => 'marketcrm_b12_restore_test', 'user' => 'marketcrm_b12_restore'], IsolatedApplication::identity($env, 'target'));
        $env['DB_DATABASE'] = 'marketcrm_dev';
        $this->expectException(\RuntimeException::class);
        IsolatedApplication::identity($env, 'target');
    }

    public function test_row_digest_preserves_null_zero_and_order_independent_columns(): void
    {
        self::assertSame(FixtureManifest::digest(['a' => null, 'b' => '0']), FixtureManifest::digest(['b' => '0', 'a' => null]));
        self::assertNotSame(FixtureManifest::digest(['a' => null]), FixtureManifest::digest(['a' => '0']));
    }

    private static function id(int $number): string
    {
        return '12345678-1234-4234-8234-'.str_pad((string) $number, 12, '0', STR_PAD_LEFT);
    }

    private function fixture(): array
    {
        $first = self::id(1);
        $second = self::id(2);
        $files = [];
        foreach (FixtureManifest::PURPOSES as $index => $purpose) {
            $files[] = ['id' => self::id(100 + $index), 'purpose' => $purpose, 'sha256' => str_repeat('a', 64), 'size' => 32,
                'path' => 'images/'.self::id(100 + $index).'.png', 'api_path' => '/api/v1/attachments/'.self::id(100 + $index), 'allowed_actor_id' => $first, 'denied_actor_id' => $second];
        }

        return ['format_version' => 1, 'kind' => 'B12_APPLICATION_FIXTURE', 'fixture_id' => self::id(3), 'clock_now' => '2026-12-05T10:00:00.123456Z',
            'site_ids' => ['source' => self::id(4), 'destination' => self::id(5)],
            'actors' => [['id' => $first, 'role' => 'manager', 'token_encrypted' => 'opaque-fixture'], ['id' => $second, 'role' => 'other', 'token_encrypted' => 'opaque-fixture']],
            'attachments' => $files, 'documents' => [['id' => self::id(6), 'type' => 'SALE', 'api_path' => '/api/v1/sales/'.self::id(6), 'allowed_actor_id' => $first, 'denied_actor_id' => $second]],
            'expected_inventory' => [['site_id' => self::id(4), 'location_type' => 'SITE', 'lot_id' => self::id(7), 'condition' => 'SELLABLE', 'qty' => '1.001']],
            'frozen' => [['table' => 'shift_close_snapshots', 'id' => self::id(8), 'sha256' => str_repeat('b', 64)]],
            'replay' => ['actor_id' => $first, 'operation' => 'sales.post', 'request_key' => 'fixture-request', 'source_document_id' => self::id(6), 'input_encrypted' => 'opaque-fixture', 'result_sha256' => str_repeat('c', 64)],
            'export' => ['id' => self::id(9), 'owner_actor_id' => $first, 'denied_actor_id' => $second, 'sha256' => str_repeat('d', 64), 'size' => 32],
            'valuation' => ['request_ids' => [self::id(10)], 'lot_id' => self::id(7), 'current_cost_version_id' => self::id(11),
                'cost_markers' => ['before' => '2026-12-03T10:00:00Z', 'v1' => '2026-12-04T10:00:00Z', 'v2' => '2026-12-05T10:00:00Z']],
            'notifications' => ['event_ids' => [self::id(12)], 'expired_event_id' => self::id(12)], 'crypto' => ['installation_id' => self::id(13), 'fid_hash' => str_repeat('e', 64)]];
    }
}
