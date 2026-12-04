<?php

namespace Tests\Feature\Core\Identity;

use App\Livewire\Identity\Roles;
use App\Livewire\Identity\Sites;
use App\Livewire\Identity\Users;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Modules\Identity\IdentityAdministration;
use App\Support\Database\TestDatabaseGuard;
use App\Support\Http\FormSiteSelection;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\UsesCommittedTransferDatabase;

class IdentityUiTest extends TestCase
{
    use DatabaseMigrations, UsesCommittedTransferDatabase {
        UsesCommittedTransferDatabase::runDatabaseMigrations insteadof DatabaseMigrations;
    }

    private User $manager;

    protected function beforeRefreshingDatabase(): void
    {
        app(TestDatabaseGuard::class)->assertSafe();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $this->manager = User::factory()->create();
        $this->manager->roles()->attach(Role::where('code', 'manager')->sole());
        $this->actingAs($this->manager);
    }

    public function test_manager_creates_site_from_livewire_and_can_read_saved_row(): void
    {
        Livewire::test(Sites::class)->call('create')
            ->set('form.code', 'DIEM_MOI')->set('form.name', 'Điểm mới')->set('form.location_note', 'Dãy B')
            ->call('save')->assertHasNoErrors()->assertSet('formOpen', false)->assertSee('Điểm mới')->assertSee('Đã lưu thành công');
        $this->assertDatabaseHas('sites', ['code' => 'DIEM_MOI', 'name' => 'Điểm mới', 'opening_status' => 'NOT_READY', 'version' => 1]);
    }

    public function test_validation_keeps_form_values_and_does_not_write_partial_site(): void
    {
        Livewire::test(Sites::class)->call('create')->set('form.name', 'Tên giữ lại')
            ->call('save')->assertHasErrors('form.code')->assertSet('form.name', 'Tên giữ lại')->assertSet('formOpen', true);
        $this->assertDatabaseMissing('sites', ['name' => 'Tên giữ lại']);
    }

    public function test_user_creation_assigns_roles_and_sites_without_rendering_password_hashes(): void
    {
        $site = Site::factory()->create();
        $staff = Role::where('code', 'staff')->sole();
        Livewire::test(Users::class)->call('create')
            ->set('form.name', 'Nhân viên mới')->set('form.username', 'New.Staff')->set('form.email', 'new-staff@example.test')->set('form.password', 'Local-fixture-pass-123')
            ->set('form.role_ids', [$staff->id])->set('form.site_ids', [$site->id])
            ->call('save')->assertHasNoErrors()->assertSee('new.staff')->assertSee('new-staff@example.test')->assertDontSee('Local-fixture-pass-123');
        $user = User::where('email', 'new-staff@example.test')->sole();
        $this->assertTrue($user->roles()->whereKey($staff->id)->exists());
        $this->assertTrue($user->sites()->whereKey($site->id)->exists());
        $this->assertSame('new.staff', $user->username);
        Livewire::test(Users::class)->set('search', 'new.staff')->assertSee('Nhân viên mới');
        Livewire::test(Users::class)->call('edit', $user->id)->assertSet('form.username', 'new.staff')->assertSet('form.password', '');
        $this->get('/crm/users')->assertOk()->assertDontSee($user->getRawOriginal('password'), false);
    }

    public function test_user_creation_requires_a_valid_unique_username_and_preserves_unsaved_fields(): void
    {
        User::factory()->create(['username' => 'existing.staff']);
        $component = Livewire::test(Users::class)->call('create')
            ->set('form.name', 'Tên giữ lại')->set('form.email', 'username-check@example.test')->set('form.password', 'Local-fixture-pass-123');
        $component->call('save')->assertHasErrors('form.username')->assertSet('form.name', 'Tên giữ lại')->assertSet('formOpen', true);
        $component->set('form.username', 'Existing.Staff')->call('save')->assertHasErrors('form.username');
        $component->set('form.username', 'invalid username')->call('save')->assertHasErrors('form.username');
        $this->assertDatabaseMissing('users', ['email' => 'username-check@example.test']);
    }

    public function test_role_form_saves_explicit_permission_selection(): void
    {
        $permission = Permission::where('code', 'catalog.view')->sole();
        Livewire::test(Roles::class)->call('create')->set('form.code', 'lookup-only')->set('form.name', 'Chỉ tra cứu')
            ->set('form.permission_ids', [$permission->id])->call('save')->assertHasNoErrors()->assertSee('Chỉ tra cứu');
        $this->assertSame([$permission->id], Role::where('code', 'lookup-only')->sole()->permissions()->pluck('permissions.id')->all());
    }

    public function test_admin_search_accepts_vietnamese_names_and_treats_wildcards_literally(): void
    {
        Role::factory()->create(['code' => 'special-role', 'name' => 'Tổ trưởng đóng ca']);
        Livewire::test(Roles::class)->set('search', 'Tổ trưởng')->assertSee('Tổ trưởng đóng ca');
        Site::factory()->create(['name' => 'Điểm thử 100%']);
        Site::factory()->create(['name' => 'Điểm thử 1000']);
        Livewire::test(Sites::class)->set('search', 'Điểm thử 100%')->assertSee('Điểm thử 100%')->assertDontSee('Điểm thử 1000');
        User::factory()->create(['name' => 'Nhân viên kiểm thử']);
        Livewire::test(Users::class)->set('search', 'Nhân viên kiểm thử')->assertSee('Nhân viên kiểm thử');
    }

    public function test_stale_site_edit_keeps_input_and_does_not_overwrite_newer_version(): void
    {
        $site = Site::factory()->create();
        $component = Livewire::test(Sites::class)->call('edit', $site->id)->set('form.name', 'Bản cũ đang sửa');
        app(IdentityAdministration::class)->saveSite($this->manager, (string) Str::uuid(), [
            'code' => $site->code, 'name' => 'Tên mới đã xác nhận', 'location_note' => '', 'is_active' => true, 'version' => 1,
        ], $site->id);
        $component->call('save')->assertSet('formOpen', true)->assertSet('form.name', 'Bản cũ đang sửa');
        $this->assertNotSame('', $component->get('failure'));
        $this->assertSame('Tên mới đã xác nhận', $site->fresh()->name);
        $this->assertSame(2, $site->fresh()->version);
    }

    public function test_staff_cannot_open_admin_urls_or_invoke_admin_component_actions(): void
    {
        $staff = User::factory()->create();
        $staff->roles()->attach(Role::where('code', 'staff')->sole());
        $this->actingAs($staff);
        foreach (['sites', 'users', 'roles'] as $path) {
            $this->get('/crm/'.$path)->assertForbidden();
        }
        Livewire::test(Sites::class)->assertForbidden();
    }

    public function test_open_admin_form_rechecks_permissions_when_saving(): void
    {
        $component = Livewire::test(Sites::class)->call('create')->set('form.code', 'DENIED')->set('form.name', 'Không được lưu');
        $this->manager->roles()->detach();
        $component->call('save')->assertForbidden();
        $this->assertDatabaseMissing('sites', ['code' => 'DENIED']);
    }

    public function test_command_site_selection_rejects_unassigned_site(): void
    {
        $own = Site::factory()->create(['name' => 'Điểm được giao']);
        $other = Site::factory()->create(['name' => 'Điểm không được giao']);
        $staff = User::factory()->create();
        $staff->roles()->attach(Role::where('code', 'staff')->sole());
        $staff->sites()->attach($own);
        $this->actingAs($staff);
        $sites = FormSiteSelection::sites($staff, ['sales.create']);
        $this->assertSame([$own->id], $sites->modelKeys());
        $this->assertSame($own->id, FormSiteSelection::resolve($sites));
        $this->expectException(HttpException::class);
        FormSiteSelection::resolve($sites, $other->id);
    }

    public function test_command_site_selection_rechecks_removed_assignment(): void
    {
        $site = Site::factory()->create();
        $this->manager->sites()->attach($site);
        $this->assertSame($site->id, FormSiteSelection::resolve(FormSiteSelection::sites($this->manager, ['sales.create'])));
        $this->manager->sites()->detach();
        $this->expectException(HttpException::class);
        FormSiteSelection::resolve(FormSiteSelection::sites($this->manager, ['sales.create']), $site->id);
    }

    public function test_stale_web_session_cannot_continue_after_password_is_reset_elsewhere(): void
    {
        $this->get('/crm/dashboard')->assertOk();
        $staleSession = session()->all();
        User::query()->findOrFail($this->manager->id)->forceFill(['password' => 'Reset-fixture-password-123'])->save();
        Auth::forgetGuards();
        $this->withSession($staleSession)->get('/crm/dashboard')->assertRedirect('/login');
        $this->assertGuest();
    }
}
