<?php

namespace Tests\Feature\Core\Identity;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Modules\Identity\Access;
use Database\Seeders\PermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Tests\TestCase;

class AccessTest extends TestCase
{
    public function test_manager_has_no_implicit_permission_or_site_bypass(): void
    {
        $user = User::factory()->create();
        $role = Role::factory()->create(['code' => 'manager']);
        $site = Site::factory()->create();
        $permission = Permission::factory()->create(['code' => 'costs.view']);
        $user->roles()->attach($role);
        $access = app(Access::class);
        $this->assertFalse($access->allows($user, 'costs.view', $site->id));
        $role->permissions()->attach($permission);
        $this->assertFalse($access->allows($user, 'costs.view', $site->id));
        $user->sites()->attach($site);
        $this->assertTrue($access->allows($user, 'costs.view', $site->id));
        $this->assertFalse($access->allows($user, 'costs.view'));
        $this->assertFalse($access->allows($user, 'costs.view', Site::factory()->create()->id));
    }

    public function test_current_database_permissions_override_stale_loaded_relations(): void
    {
        $user = User::factory()->create();
        $site = Site::factory()->create();
        $role = Role::factory()->create();
        $permission = Permission::factory()->create(['code' => 'sales.create']);
        $role->permissions()->attach($permission);
        $user->roles()->attach($role);
        $user->sites()->attach($site);
        $user->load('roles.permissions', 'sites');
        $this->assertTrue(app(Access::class)->allows($user, 'sales.create', $site->id));
        $role->permissions()->detach($permission);
        $this->assertFalse(app(Access::class)->allows($user, 'sales.create', $site->id));
    }

    public function test_global_catalog_management_requires_explicit_global_permission(): void
    {
        $user = User::factory()->create();
        $role = Role::factory()->create();
        $role->permissions()->attach(Permission::factory()->create(['code' => 'catalog.manage', 'is_site_scoped' => false]));
        $user->roles()->attach($role);
        $this->assertTrue(app(Access::class)->allows($user, 'catalog.manage'));
        $this->assertFalse(app(Access::class)->allows($user, 'suppliers.manage'));
        $this->assertSame([], app(Access::class)->sites($user)->all());
    }

    public function test_inactive_site_keeps_authorized_history_but_active_site_list_and_account_are_filtered(): void
    {
        $user = User::factory()->create();
        $active = Site::factory()->create();
        $inactive = Site::factory()->create(['is_active' => false]);
        Site::factory()->create();
        $role = Role::factory()->create();
        $role->permissions()->attach(Permission::factory()->create(['code' => 'notifications.view']));
        $user->roles()->attach($role);
        $user->sites()->attach([$active->id, $inactive->id]);
        $this->assertSame([$active->id], app(Access::class)->sites($user)->modelKeys());
        $this->assertCount(2, app(Access::class)->sites($user, false));
        $this->assertTrue(app(Access::class)->allows($user, 'notifications.view', $inactive->id));
        $user->forceFill(['is_active' => false])->save();
        $this->assertFalse(app(Access::class)->allows($user, 'notifications.view', $active->id));
        $this->assertCount(0, app(Access::class)->sites($user, false));
    }

    public function test_unauthorized_action_throws_instead_of_only_hiding_ui(): void
    {
        $this->expectException(AuthorizationException::class);
        app(Access::class)->authorize(User::factory()->create(), 'identity.manage');
    }

    public function test_default_leader_and_staff_have_no_cost_hold_release_or_refund_permissions(): void
    {
        $this->seed(PermissionSeeder::class);
        foreach (['leader', 'staff'] as $code) {
            $permissions = Role::query()->where('code', $code)->sole()->permissions()->pluck('code')->all();
            foreach (['costs.view', 'costs.manage', 'sales.prices.correct', 'hold.release', 'refund.approve', 'refund.pay', 'identity.manage'] as $forbidden) {
                $this->assertNotContains($forbidden, $permissions);
            }
        }
        $this->assertSame(Permission::count(), Role::query()->where('code', 'manager')->sole()->permissions()->count());
    }
}
