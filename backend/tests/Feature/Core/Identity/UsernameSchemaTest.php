<?php

namespace Tests\Feature\Core\Identity;

use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Support\Database\TestDatabaseGuard;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\InvalidatesTestSchema;
use Tests\Support\UsesCommittedTransferDatabase;

class UsernameSchemaTest extends TestCase
{
    use DatabaseMigrations, UsesCommittedTransferDatabase {
        UsesCommittedTransferDatabase::runDatabaseMigrations insteadof DatabaseMigrations;
    }
    use InvalidatesTestSchema;

    protected function beforeRefreshingDatabase(): void
    {
        app(TestDatabaseGuard::class)->assertSafe();
    }

    public function test_upgrade_backfills_normalized_collision_safe_usernames_and_preserves_every_legacy_field_and_assignment(): void
    {
        $emails = ['Mixed.Name@one.test', 'mixed.name@two.test', 'a+b@one.test', 'a-b@two.test', str_repeat('L', 64).'@one.test', str_repeat('l', 64).'@two.test', '___@fallback.test'];
        foreach ($emails as $index => $email) {
            User::factory()->create(['id' => sprintf('00000000-0000-4000-8000-%012d', $index + 1), 'email' => $email, 'version' => 7]);
        }
        $first = User::query()->orderBy('id')->firstOrFail();
        $first->roles()->attach(Role::factory()->create());
        $first->sites()->attach(Site::factory()->create());
        $migration = require database_path('migrations/core/2026_12_03_100000_add_usernames_to_users_table.php');
        $migration->down();
        $before = $this->legacyRows();
        $roles = DB::table('role_user')->get()->toJson();
        $sites = DB::table('user_sites')->get()->toJson();

        $migration->up();

        $this->assertSame(['mixed.name', 'mixed.name.2', 'a-b', 'a-b.2', str_repeat('l', 64), str_repeat('l', 62).'.2', 'user'], DB::table('users')->orderBy('id')->pluck('username')->all());
        $this->assertSame($before, $this->legacyRows());
        $this->assertSame($roles, DB::table('role_user')->get()->toJson());
        $this->assertSame($sites, DB::table('user_sites')->get()->toJson());
        $after = DB::table('users')->orderBy('id')->get()->toJson();
        $migration->up();
        $this->assertSame($after, DB::table('users')->orderBy('id')->get()->toJson(), 'Retry must not rename accounts or rewrite passwords/timestamps.');
    }

    public function test_retry_completes_an_existing_nullable_column_and_preserves_already_backfilled_names(): void
    {
        $first = User::factory()->create(['email' => 'reserved.login@one.test']);
        $second = User::factory()->create(['email' => 'reserved.login@two.test']);
        $migration = require database_path('migrations/core/2026_12_03_100000_add_usernames_to_users_table.php');
        $migration->down();
        Schema::table('users', fn (Blueprint $table) => $table->string('username', 64)->charset('ascii')->collation('ascii_general_ci')->nullable());
        DB::table('users')->where('id', $first->id)->update(['username' => 'reserved.login']);
        $before = $this->legacyRows();

        $migration->up();

        $this->assertSame('reserved.login', DB::table('users')->where('id', $first->id)->value('username'));
        $this->assertSame('reserved.login.2', DB::table('users')->where('id', $second->id)->value('username'));
        $this->assertSame($before, $this->legacyRows());
        $this->assertTrue(Schema::hasIndex('users', 'users_username_unique'));
        $this->assertSame('NO', DB::selectOne("SELECT IS_NULLABLE AS nullable FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND COLUMN_NAME='username'")->nullable);
    }

    public function test_native_username_column_rejects_case_variant_duplicates_and_null_values(): void
    {
        $first = User::factory()->create(['username' => 'native.user']);
        $second = User::factory()->create();
        $column = DB::selectOne("SELECT CHARACTER_MAXIMUM_LENGTH AS length, CHARACTER_SET_NAME AS charset_name, COLLATION_NAME AS collation_name, IS_NULLABLE AS nullable FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND COLUMN_NAME='username'");
        $this->assertSame(64, (int) $column->length);
        $this->assertSame('ascii', $column->charset_name);
        $this->assertSame('ascii_general_ci', $column->collation_name);
        $this->assertSame('NO', $column->nullable);
        foreach (['NATIVE.USER' => 1062, '' => 1048] as $value => $expectedCode) {
            try {
                DB::table('users')->where('id', $second->id)->update(['username' => $value === '' ? null : $value]);
                $this->fail('Native username constraint must reject the update.');
            } catch (QueryException $error) {
                $this->assertSame($expectedCode, (int) $error->errorInfo[1]);
            }
        }
        $this->assertSame('native.user', $first->fresh()->username);
        $this->assertSame($second->username, $second->fresh()->username);
    }

    /** @return array<int, array<string, mixed>> */
    private function legacyRows(): array
    {
        return DB::table('users')->orderBy('id')->get()->map(function ($row): array {
            $values = (array) $row;
            unset($values['username']);

            return $values;
        })->all();
    }
}
