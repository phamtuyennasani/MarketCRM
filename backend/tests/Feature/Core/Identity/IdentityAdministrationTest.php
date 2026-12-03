<?php

namespace Tests\Feature\Core\Identity;

use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\RequestResult;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Modules\Identity\IdentityAdministration;
use App\Support\Database\TestDatabaseGuard;
use App\Support\Errors\DomainError;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\Support\AuthenticatesApiDevice;
use Tests\Support\UsesCommittedTransferDatabase;

class IdentityAdministrationTest extends TestCase
{
    use AuthenticatesApiDevice;
    use DatabaseMigrations, UsesCommittedTransferDatabase {
        UsesCommittedTransferDatabase::runDatabaseMigrations insteadof DatabaseMigrations;
    }

    protected function beforeRefreshingDatabase(): void
    {
        app(TestDatabaseGuard::class)->assertSafe();
    }

    public function test_create_and_update_site_replay_before_unique_and_stale_version_checks(): void
    {
        $actor = $this->admin();
        $action = app(IdentityAdministration::class);
        $data = ['code' => 'D01', 'name' => 'Điểm 1', 'location_note' => 'Cổng phía đông', 'is_active' => true];
        $first = $action->saveSite($actor, 'create-site', $data);
        $this->assertEquals($first, $action->saveSite($actor, 'create-site', $data));
        $this->assertSame(1, $first['version']);
        $site = Site::query()->findOrFail($first['document_id']);
        $this->assertSame('NOT_READY', $site->opening_status);
        $this->assertNull($site->ready_at);
        $edit = [...$data, 'name' => 'Điểm 1 mới', 'version' => 1];
        $updated = $action->saveSite($actor, 'update-site', $edit, $site->id);
        $this->assertSame(2, $updated['version']);
        $this->assertEquals($updated, $action->saveSite($actor, 'update-site', $edit, $site->id));
        $this->assertSame(1, Site::count());
        $this->assertSame(2, RequestResult::count());
        $this->assertSame(4, AuditLog::count());
        try {
            $action->saveSite($actor, 'stale-site', $edit, $site->id);
            $this->fail('Stale version must be rejected.');
        } catch (DomainError $exception) {
            $this->assertSame('VERSION_CONFLICT', $exception->errorCode);
        }
        $this->assertSame('Điểm 1 mới', $site->fresh()->name);
        $this->assertSame(2, RequestResult::count());
    }

    public function test_direct_action_rejects_unauthorized_actor_and_unknown_privilege_fields(): void
    {
        $data = ['code' => 'D01', 'name' => 'Điểm 1', 'is_active' => true];
        try {
            app(IdentityAdministration::class)->saveSite(User::factory()->create(), 'denied-site', $data);
            $this->fail('Action must authorize independently of UI.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('sites', 0);
        }
        try {
            app(IdentityAdministration::class)->saveSite($this->admin(), 'forged-ready', [...$data, 'opening_status' => 'READY']);
            $this->fail('Client must not set readiness.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('sites', 0);
        }
        $this->assertDatabaseCount('request_results', 0);
    }

    public function test_create_user_assigns_only_valid_ids_and_never_audits_password(): void
    {
        $actor = $this->admin();
        $role = Role::factory()->create();
        $site = Site::factory()->create();
        $data = ['name' => 'Nhân viên', 'email' => 'new.staff@marketcrm.test', 'password' => 'Sensitive-test-password-123', 'is_active' => true, 'role_ids' => [$role->id], 'site_ids' => [$site->id]];
        $result = app(IdentityAdministration::class)->saveUser($actor, 'new-user', $data);
        $user = User::query()->findOrFail($result['document_id']);
        $this->assertTrue(Hash::check($data['password'], $user->password));
        $this->assertSame('new.staff', $user->username);
        $this->assertSame([$role->id], $user->roles()->pluck('roles.id')->all());
        $this->assertSame([$site->id], $user->sites()->pluck('sites.id')->all());
        $this->assertSame(1, $user->version);
        $this->assertStringNotContainsString($data['password'], AuditLog::all()->toJson());
        $this->assertEquals($result, app(IdentityAdministration::class)->saveUser($actor, 'new-user', $data));
        $this->assertSame(2, User::count());
    }

    public function test_username_is_normalized_and_renamed_without_changing_the_password_or_legacy_updates(): void
    {
        $actor = $this->admin();
        $data = ['name' => 'Tài khoản riêng', 'username' => '  Employee.01  ', 'email' => 'contact@example.test', 'password' => 'Sensitive-test-password-123', 'is_active' => true, 'role_ids' => [], 'site_ids' => []];
        $action = app(IdentityAdministration::class);
        $created = $action->saveUser($actor, 'username-create', $data);
        $user = User::query()->findOrFail($created['document_id']);
        $this->assertSame('employee.01', $user->username);
        $hash = $user->password;
        unset($data['password']);
        $data['username'] = 'Employee.02';
        $action->saveUser($actor, 'username-edit', [...$data, 'version' => 1], $user->id);
        $this->assertSame('employee.02', $user->fresh()->username);
        $this->assertSame($hash, $user->fresh()->password);
        unset($data['username']);
        $action->saveUser($actor, 'legacy-user-edit', [...$data, 'version' => 2], $user->id);
        $this->assertSame('employee.02', $user->fresh()->username);
        $this->assertSame($hash, $user->fresh()->password);
        $this->assertStringContainsString('employee.02', AuditLog::all()->toJson());
        $this->assertStringNotContainsString($hash, AuditLog::all()->toJson());
    }

    public function test_removing_site_assignment_revokes_existing_access_in_the_same_command(): void
    {
        $actor = $this->admin();
        $user = User::factory()->create();
        $site = Site::factory()->create();
        $role = Role::factory()->create();
        $user->roles()->attach($role);
        $user->sites()->attach($site);
        $device = $this->authenticateApiDevice($user);
        $result = app(IdentityAdministration::class)->saveUser($actor, 'remove-site', ['name' => $user->name, 'email' => $user->email, 'is_active' => true, 'role_ids' => [$role->id], 'site_ids' => [], 'version' => 1], $user->id);
        $this->assertSame(2, $result['version']);
        $this->assertCount(0, $user->sites()->get());
        $this->assertNotNull($device->fresh()->revoked_at);
        $this->assertSame(0, $user->tokens()->count());
        $this->assertTrue($user->fresh()->is_active);
    }

    public function test_clearing_role_permissions_revokes_devices_without_granting_privilege_by_role_name(): void
    {
        $actor = $this->admin();
        $role = Role::factory()->create();
        $role->permissions()->attach(Permission::factory()->create(['code' => 'sales.create']));
        $user = User::factory()->create();
        $user->roles()->attach($role);
        $device = $this->authenticateApiDevice($user);
        app(IdentityAdministration::class)->saveRole($actor, 'clear-role', ['code' => 'manager', 'name' => 'Quản lý chỉ tên', 'permission_ids' => [], 'version' => 1], $role->id);
        $this->assertCount(0, $role->permissions()->get());
        $this->assertNotNull($device->fresh()->revoked_at);
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_replay_rechecks_current_permission_and_does_not_leak_saved_result(): void
    {
        $actor = $this->admin();
        $data = ['code' => 'D01', 'name' => 'Điểm 1', 'is_active' => true];
        app(IdentityAdministration::class)->saveSite($actor, 'site-replay', $data);
        $actor->roles()->detach();
        $this->expectException(AuthorizationException::class);
        app(IdentityAdministration::class)->saveSite($actor, 'site-replay', $data);
    }

    public function test_self_deactivation_cannot_commit_a_result_the_actor_can_no_longer_authorize(): void
    {
        $actor = $this->admin();
        $device = $this->authenticateApiDevice($actor);
        try {
            app(IdentityAdministration::class)->saveUser($actor, 'disable-self', ['name' => $actor->name, 'email' => $actor->email, 'is_active' => false, 'role_ids' => $actor->roles()->pluck('roles.id')->all(), 'site_ids' => [], 'version' => 1], $actor->id);
            $this->fail('Result authorization must roll back self lockout.');
        } catch (AuthorizationException) {
            $this->assertTrue($actor->fresh()->is_active);
        }
        $this->assertNull($device->fresh()->revoked_at);
        $this->assertNotNull($device->fresh()->token_id);
        $this->assertSame(0, RequestResult::count());
        $this->assertSame(0, AuditLog::count());
    }

    public function test_forged_permission_id_is_rejected_without_changing_role(): void
    {
        $actor = $this->admin();
        $role = Role::factory()->create();
        try {
            app(IdentityAdministration::class)->saveRole($actor, 'forged-permission', ['code' => $role->code, 'name' => 'Sửa quyền', 'permission_ids' => ['00000000-0000-4000-8000-000000000000'], 'version' => 1], $role->id);
            $this->fail('Unknown permission must be rejected.');
        } catch (ValidationException) {
            $this->assertSame(1, $role->fresh()->version);
        }
        $this->assertSame(0, RequestResult::count());
    }

    private function admin(): User
    {
        $permission = Permission::query()->firstOrCreate(['code' => 'identity.manage'], ['name' => 'Quản trị', 'is_site_scoped' => false]);
        $role = Role::factory()->create();
        $role->permissions()->attach($permission);
        $user = User::factory()->create();
        $user->roles()->attach($role);

        return $user;
    }
}
