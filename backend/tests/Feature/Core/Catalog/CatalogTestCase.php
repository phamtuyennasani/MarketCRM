<?php

namespace Tests\Feature\Core\Catalog;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\Database\TestDatabaseGuard;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\TestCase;
use Tests\Support\AuthenticatesApiDevice;
use Tests\Support\UsesCommittedTransferDatabase;

abstract class CatalogTestCase extends TestCase
{
    use AuthenticatesApiDevice;
    use DatabaseMigrations, UsesCommittedTransferDatabase {
        UsesCommittedTransferDatabase::runDatabaseMigrations insteadof DatabaseMigrations;
    }

    protected function beforeRefreshingDatabase(): void
    {
        app(TestDatabaseGuard::class)->assertSafe();
    }

    protected function actorWith(array $permissions, array $sites = []): User
    {
        $actor = User::factory()->create();
        $role = Role::factory()->create();
        foreach ($permissions as $code) {
            $permission = Permission::query()->firstOrCreate(['code' => $code], ['name' => $code,
                'is_site_scoped' => ! in_array($code, ['catalog.manage', 'suppliers.manage', 'customers.manage', 'identity.manage', 'stock.market.view'], true)]);
            $role->permissions()->syncWithoutDetaching([$permission->id]);
        }
        $actor->roles()->attach($role);
        foreach ($sites as $site) {
            $actor->sites()->attach($site);
        }

        return $actor;
    }
}
