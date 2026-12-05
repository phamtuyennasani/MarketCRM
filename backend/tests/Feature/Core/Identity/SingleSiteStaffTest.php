<?php

declare(strict_types=1);

namespace Tests\Feature\Core\Identity;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Models\UserSiteAssignmentHistory;
use App\Modules\Identity\Access;
use App\Modules\Identity\IdentityAdministration;
use App\Modules\Identity\Queries\IdentityQuery;
use App\Support\Database\TestDatabaseGuard;
use App\Support\Http\PageParameters;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Validation\ValidationException;
use Tests\Support\AuthenticatesApiDevice;
use Tests\Support\UsesCommittedTransferDatabase;

final class SingleSiteStaffTest extends TestCase
{
    use AuthenticatesApiDevice;
    use DatabaseMigrations, UsesCommittedTransferDatabase {
        UsesCommittedTransferDatabase::runDatabaseMigrations insteadof DatabaseMigrations;
    }

    protected function beforeRefreshingDatabase(): void
    {
        app(TestDatabaseGuard::class)->assertSafe();
    }

    public function test_staff_and_leader_require_exactly_one_active_site_and_cannot_bypass_via_role_stacking(): void
    {
        $this->seed(PermissionSeeder::class);
        $admin = $this->admin();
        $siteA = Site::factory()->create(['code' => 'S01', 'is_active' => true]);
        $siteB = Site::factory()->create(['code' => 'S02', 'is_active' => true]);
        $inactiveSite = Site::factory()->create(['code' => 'S03', 'is_active' => false]);
        $staffRole = Role::query()->where('code', 'staff')->sole();
        $leaderRole = Role::query()->where('code', 'leader')->sole();
        $managerRole = Role::query()->where('code', 'manager')->sole();
        $action = app(IdentityAdministration::class);

        $base = ['name' => 'Nhân viên 1', 'email' => 'nv1@marketcrm.test', 'password' => 'Strong-pass-1234', 'is_active' => true];

        // 0 sites rejected
        try {
            $action->saveUser($admin, 'staff-zero', [...$base, 'role_ids' => [$staffRole->id], 'site_ids' => []]);
            $this->fail('Staff without a site must be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('site_ids', $e->errors());
        }

        // 2 sites rejected
        try {
            $action->saveUser($admin, 'staff-two', [...$base, 'role_ids' => [$leaderRole->id], 'site_ids' => [$siteA->id, $siteB->id]]);
            $this->fail('Leader with 2 sites must be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('site_ids', $e->errors());
        }

        // Role stacking (manager + staff) with 2 sites rejected
        try {
            $action->saveUser($admin, 'staff-stacked', [...$base, 'role_ids' => [$managerRole->id, $staffRole->id], 'site_ids' => [$siteA->id, $siteB->id]]);
            $this->fail('Stacking manager + staff roles must not bypass single-site enforcement.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('site_ids', $e->errors());
        }

        // Inactive site rejected on initial assignment
        try {
            $action->saveUser($admin, 'staff-inactive-site', [...$base, 'role_ids' => [$staffRole->id], 'site_id' => $inactiveSite->id]);
            $this->fail('Assigning staff to inactive site must be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('site_ids', $e->errors());
        }

        // Pure manager (without staff/leader) can hold multiple sites
        $mgr = $action->saveUser($admin, 'pure-manager', [
            'name' => 'Admin 2', 'email' => 'admin2@marketcrm.test', 'password' => 'Strong-pass-1234',
            'is_active' => true, 'role_ids' => [$managerRole->id], 'site_ids' => [$siteA->id, $siteB->id],
        ]);
        $this->assertFalse($mgr['single_site_required']);
        $this->assertCount(2, $mgr['site_ids']);
    }

    public function test_changing_staff_site_records_history_with_note_and_revokes_previous_access(): void
    {
        $this->seed(PermissionSeeder::class);
        $admin = $this->admin();
        $siteA = Site::factory()->create(['code' => 'S01', 'name' => 'Sạp 1']);
        $siteB = Site::factory()->create(['code' => 'S02', 'name' => 'Sạp 2']);
        $staffRole = Role::query()->where('code', 'staff')->sole();
        $action = app(IdentityAdministration::class);

        $created = $action->saveUser($admin, 'create-nv', [
            'name' => 'Nhân viên A', 'username' => 'nv.a', 'email' => 'nva@marketcrm.test',
            'password' => 'Strong-pass-1234', 'is_active' => true, 'role_ids' => [$staffRole->id],
            'site_id' => $siteA->id, 'site_change_note' => 'Phân công ban đầu vào Sạp 1',
        ]);
        $staff = User::query()->findOrFail($created['document_id']);
        $device = $this->authenticateApiDevice($staff);
        $this->assertTrue(app(Access::class)->allows($staff, 'sales.create', $siteA->id));
        $this->assertFalse(app(Access::class)->allows($staff, 'sales.create', $siteB->id));

        $moved = $action->saveUser($admin, 'move-nv', [
            'name' => 'Nhân viên A', 'username' => 'nv.a', 'email' => 'nva@marketcrm.test',
            'is_active' => true, 'role_ids' => [$staffRole->id], 'site_id' => $siteB->id,
            'site_change_note' => 'Điều động sang Sạp 2 từ đầu tuần', 'version' => 1,
        ], $staff->id);

        $this->assertSame($siteB->id, $moved['site_id']);
        $this->assertNotNull($device->fresh()->revoked_at);
        $this->assertSame(0, $staff->tokens()->count());
        $this->assertFalse(app(Access::class)->allows($staff, 'sales.create', $siteA->id));
        $this->assertTrue(app(Access::class)->allows($staff, 'sales.create', $siteB->id));

        $histories = UserSiteAssignmentHistory::query()->where('user_id', $staff->id)->orderBy('changed_at')->get();
        $this->assertCount(2, $histories);
        $this->assertNull($histories[0]->from_site_id);
        $this->assertSame($siteA->id, $histories[0]->to_site_id);
        $this->assertSame($siteA->id, $histories[1]->from_site_id);
        $this->assertSame($siteB->id, $histories[1]->to_site_id);
        $this->assertSame($admin->id, $histories[1]->changed_by);
        $this->assertSame('Điều động sang Sạp 2 từ đầu tuần', $histories[1]->note);

        // IdentityQuery exposes site-change history and site users
        $detail = app(IdentityQuery::class)->user($admin, $staff->id);
        $this->assertTrue($detail['single_site_required']);
        $this->assertSame($siteB->id, $detail['site_id']);
        $this->assertCount(2, $detail['site_assignment_history']);
        $this->assertSame('Điều động sang Sạp 2 từ đầu tuần', $detail['site_assignment_history'][0]['note']);

        $siteDetail = app(IdentityQuery::class)->site($admin, $siteB->id);
        $this->assertCount(1, $siteDetail['users']);
        $this->assertSame($staff->id, $siteDetail['users'][0]['id']);
        $this->assertSame(2, app(IdentityQuery::class)->sites($admin, [], PageParameters::fromArray(['page' => 1, 'per_page' => 20]))['total']);
    }

    public function test_runtime_access_denies_stall_writes_if_legacy_staff_has_multiple_active_sites(): void
    {
        $this->seed(PermissionSeeder::class);
        $siteA = Site::factory()->create(['is_active' => true]);
        $siteB = Site::factory()->create(['is_active' => true]);
        $staffRole = Role::query()->where('code', 'staff')->sole();
        $staff = User::factory()->create(['is_active' => true]);
        $staff->roles()->attach($staffRole);
        $staff->sites()->attach([$siteA->id, $siteB->id]);

        $access = app(Access::class);
        $this->assertFalse($access->allows($staff, 'sales.create', $siteA->id));
        $this->assertFalse($access->allows($staff, 'sales.create', $siteB->id));
        // Read history remains permitted
        $this->assertTrue($access->allows($staff, 'sales.view', $siteA->id));
    }

    public function test_custom_stall_roles_require_one_site_and_legacy_assignments_cannot_write_at_multiple_sites(): void
    {
        $this->seed(PermissionSeeder::class);
        $admin = $this->admin();
        $siteA = Site::factory()->create(['is_active' => true]);
        $siteB = Site::factory()->create(['is_active' => true]);
        $access = app(Access::class);

        foreach (['hold.release', 'shifts.close', 'cash.sources.confirm', 'cash.sessions.open', 'cash.sessions.fund', 'cash.handover', 'cash.remit'] as $index => $permission) {
            $role = Role::factory()->create(['code' => 'stall-operator-'.$index]);
            $role->permissions()->attach(Permission::query()->whereIn('code', [$permission, 'stock.view', 'shifts.view'])->pluck('id'));
            try {
                app(IdentityAdministration::class)->saveUser($admin, 'custom-stall-two-'.$index, [
                    'name' => 'Nhân viên tác nghiệp '.$index, 'email' => 'operator'.$index.'@marketcrm.test',
                    'password' => 'Strong-pass-1234', 'is_active' => true, 'role_ids' => [$role->id],
                    'site_ids' => [$siteA->id, $siteB->id],
                ]);
                $this->fail($permission.' must require a single site for a custom non-admin role.');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('site_ids', $error->errors());
            }

            // Legacy rows can predate validation; every stall permission must also deny writes at runtime.
            $legacy = User::factory()->create(['is_active' => true]);
            $legacy->roles()->attach($role);
            $legacy->sites()->attach([$siteA->id, $siteB->id]);
            $this->assertFalse($access->allows($legacy, $permission, $siteA->id), $permission);
            $this->assertFalse($access->allows($legacy, $permission, $siteB->id), $permission);
            $this->assertTrue($access->allows($legacy, 'stock.view', $siteA->id));

            $legacy->sites()->detach($siteB);
            $this->assertTrue($access->allows($legacy, $permission, $siteA->id), $permission);
            $this->assertFalse($access->allows($legacy, $permission, $siteB->id), $permission);
        }
    }

    private function admin(): User
    {
        $permission = Permission::query()->firstOrCreate(['code' => 'identity.manage'], ['name' => 'Quản trị', 'is_site_scoped' => false]);
        $role = Role::factory()->create(['code' => 'super_admin_test']);
        $role->permissions()->attach($permission);
        $user = User::factory()->create();
        $user->roles()->attach($role);

        return $user;
    }
}
