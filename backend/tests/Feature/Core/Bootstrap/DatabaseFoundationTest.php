<?php

namespace Tests\Feature\Core\Bootstrap;

use App\Models\User;
use App\Providers\DomainServiceProvider;
use App\Support\Database\TestDatabaseGuard;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use Tests\TestCase;

class DatabaseFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_mysql_connection_and_reconnect_preserve_required_session_settings(): void
    {
        $this->assertSame('mysql', DB::connection()->getDriverName());
        config(['database.connections.bootstrap_probe' => config('database.connections.mysql')]);

        try {
            foreach ([false, true] as $reconnect) {
                if ($reconnect) {
                    DB::purge('bootstrap_probe');
                }
                $settings = DB::connection('bootstrap_probe')->selectOne('SELECT VERSION() AS version, @@session.time_zone AS timezone, @@session.transaction_isolation AS isolation, @@session.sql_mode AS modes, @@session.character_set_connection AS charset');

                $this->assertStringStartsWith('8.4.', $settings->version);
                $this->assertSame('+00:00', $settings->timezone);
                $this->assertSame('READ-COMMITTED', $settings->isolation);
                $this->assertStringContainsString('STRICT_TRANS_TABLES', $settings->modes);
                $this->assertSame('utf8mb4', $settings->charset);
            }
        } finally {
            DB::purge('bootstrap_probe');
        }
    }

    public function test_report_connection_has_separate_isolation_without_mutating_write_connection(): void
    {
        try {
            $report = DB::connection('mysql_report');
            $report->beginTransaction();
            $this->assertSame('REPEATABLE-READ', $report->selectOne('SELECT @@session.transaction_isolation AS isolation')->isolation);
            $report->rollBack();

            $this->assertSame('READ-COMMITTED', DB::selectOne('SELECT @@session.transaction_isolation AS isolation')->isolation);
        } finally {
            DB::purge('mysql_report');
        }
    }

    public function test_business_uuid_columns_match_and_framework_ids_keep_their_types(): void
    {
        foreach ([['users', 'id'], ['sessions', 'user_id'], ['personal_access_tokens', 'tokenable_id'], ['passkeys', 'user_id']] as [$table, $column]) {
            $definition = DB::selectOne('SELECT DATA_TYPE AS type, CHARACTER_MAXIMUM_LENGTH AS length, COLLATION_NAME AS collation FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$table, $column]);
            $this->assertNotNull($definition, "$table.$column is missing");
            $this->assertSame('char', $definition->type);
            $this->assertSame(36, (int) $definition->length);
            $this->assertSame('ascii_bin', $definition->collation);
        }

        $session = DB::selectOne("SELECT DATA_TYPE AS type FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sessions' AND COLUMN_NAME = 'id'");
        $job = DB::selectOne("SELECT DATA_TYPE AS type FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'jobs' AND COLUMN_NAME = 'id'");
        $this->assertSame('varchar', $session->type);
        $this->assertSame('bigint', $job->type);

        $user = User::factory()->create();
        $this->assertTrue(Str::isUuid($user->id));
        $token = $user->createToken('bootstrap-test')->accessToken;
        $this->assertSame($user->id, $token->tokenable_id);
        $this->assertTrue($token->tokenable->is($user));
    }

    public function test_all_application_tables_use_innodb_and_user_timestamps_have_microseconds(): void
    {
        $tables = DB::select('SELECT TABLE_NAME AS name, ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = ?', ['BASE TABLE']);
        $this->assertNotEmpty($tables);
        foreach ($tables as $table) {
            $this->assertSame('InnoDB', $table->engine, $table->name);
        }

        $timestamp = DB::selectOne("SELECT DATA_TYPE AS type, DATETIME_PRECISION AS precision_value FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'created_at'");
        $this->assertSame('datetime', $timestamp->type);
        $this->assertSame(6, (int) $timestamp->precision_value);
    }

    public function test_session_user_foreign_key_rejects_unknown_user(): void
    {
        $this->expectException(QueryException::class);

        DB::table('sessions')->insert([
            'id' => Str::random(40),
            'user_id' => (string) Str::uuid(),
            'payload' => '',
            'last_activity' => time(),
        ]);
    }

    public function test_user_timestamps_round_trip_all_six_microsecond_digits(): void
    {
        $createdAt = CarbonImmutable::parse('2026-12-02 04:05:06.123456', 'UTC');
        $updatedAt = CarbonImmutable::parse('2026-12-02 04:05:07.654321', 'UTC');
        $verifiedAt = CarbonImmutable::parse('2026-12-02 04:05:08.112233', 'UTC');
        $user = User::factory()->create([
            'created_at' => $createdAt,
            'updated_at' => $updatedAt,
            'email_verified_at' => $verifiedAt,
        ]);

        $raw = DB::table('users')->where('id', $user->id)->first();
        $reloaded = $user->fresh();

        foreach (['created_at' => $createdAt, 'updated_at' => $updatedAt, 'email_verified_at' => $verifiedAt] as $field => $expected) {
            $this->assertSame($expected->format('Y-m-d H:i:s.u'), $raw->{$field});
            $this->assertSame($expected->format('Y-m-d H:i:s.u'), $reloaded->{$field}->format('Y-m-d H:i:s.u'));
            $this->assertSame('UTC', $reloaded->{$field}->timezoneName);
        }
    }

    public function test_rollback_command_is_rejected_in_local_environment_without_changing_schema_or_rows(): void
    {
        $user = User::factory()->create();
        $before = (array) DB::table('users')->where('id', $user->id)->first();
        $migrationCount = DB::table('migrations')->count();
        $environment = $this->app['env'];
        $this->app['env'] = 'local';

        try {
            try {
                Artisan::call('migrate:rollback', ['--force' => true]);
                $this->fail('Destructive command was allowed in local environment.');
            } catch (LogicException $exception) {
                $this->assertStringContainsString('Refusing database reset', $exception->getMessage());
            }
        } finally {
            $this->app['env'] = $environment;
        }

        $this->assertTrue(Schema::hasTable('users'));
        $this->assertSame($migrationCount, DB::table('migrations')->count());
        $this->assertSame($before, (array) DB::table('users')->where('id', $user->id)->first());
    }

    public function test_wipe_command_cannot_bypass_guard_by_overriding_connection_to_dev_database(): void
    {
        $user = User::factory()->create();
        $before = (array) DB::table('users')->where('id', $user->id)->first();
        $migrationCount = DB::table('migrations')->count();
        $environment = $this->app['env'];
        config(['database.connections.bootstrap_probe' => array_replace(config('database.connections.mysql'), [
            'database' => 'marketcrm_dev',
        ])]);
        $probeQueries = [];
        DB::listen(function ($query) use (&$probeQueries): void {
            if ($query->connectionName === 'bootstrap_probe') {
                $probeQueries[] = $query->sql;
            }
        });

        try {
            foreach (['local', 'testing'] as $attemptEnvironment) {
                $this->app['env'] = $attemptEnvironment;
                try {
                    Artisan::call('db:wipe', ['--database' => 'bootstrap_probe', '--force' => true]);
                    $this->fail('Connection override bypassed the destructive-command guard.');
                } catch (LogicException $exception) {
                    $this->assertStringContainsString('Refusing database reset', $exception->getMessage());
                }
            }
        } finally {
            $this->app['env'] = $environment;
            DB::purge('bootstrap_probe');
        }

        $this->assertSame([], $probeQueries, 'Guard must reject the dev connection before executing SQL.');
        $this->assertTrue(Schema::hasTable('users'));
        $this->assertSame($migrationCount, DB::table('migrations')->count());
        $this->assertSame($before, (array) DB::table('users')->where('id', $user->id)->first());
    }

    public function test_guard_accepts_the_actual_isolated_test_database(): void
    {
        app(TestDatabaseGuard::class)->assertSafe();

        $this->artisan('crm:assert-test-database')->assertSuccessful();
    }

    public function test_guard_rejects_local_environment_before_any_reset(): void
    {
        $environment = $this->app['env'];
        $this->app['env'] = 'local';
        $this->expectException(LogicException::class);

        try {
            app(TestDatabaseGuard::class)->assertSafe();
        } finally {
            $this->app['env'] = $environment;
        }
    }

    public function test_guard_rejects_database_outside_allowlist(): void
    {
        $allowlist = config('crm.test_databases');
        config(['crm.test_databases' => ['a_different_database']]);
        $this->expectException(LogicException::class);

        try {
            app(TestDatabaseGuard::class)->assertSafe();
        } finally {
            config(['crm.test_databases' => $allowlist]);
        }
    }

    public function test_unknown_schema_profile_fails_early(): void
    {
        $profile = config('crm.schema_profile');
        config(['crm.schema_profile' => 'unknown']);
        $this->expectException(InvalidArgumentException::class);

        try {
            (new DomainServiceProvider($this->app))->boot();
        } finally {
            config(['crm.schema_profile' => $profile]);
        }
    }

    public function test_profile_loads_core_migrations_without_duplicate_paths(): void
    {
        $paths = app('migrator')->paths();
        $this->assertContains(database_path('migrations/core'), $paths);
        $this->assertSame(count($paths), count(array_unique($paths)));
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        $this->assertDatabaseHas('migrations', ['migration' => '0001_01_01_000000_create_users_table']);
    }
}
