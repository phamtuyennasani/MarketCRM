<?php

declare(strict_types=1);

namespace Tests\Feature\Core\Web;

use App\Models\AuditLog;
use App\Models\AuthDevice;
use App\Models\Permission;
use App\Models\RequestResult;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Models\UserSiteAssignmentHistory;
use App\Modules\Identity\IdentityAdministration;
use App\Support\Clock\Clock;
use App\Support\Database\TestDatabaseGuard;
use Database\Seeders\PermissionSeeder;
use DateTimeImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Support\UsesCommittedTransferDatabase;
use Tests\Unit\Shared\FrozenClock;

/** ST016 edits existing employees; account creation below is native fixture setup, not a page workflow. */
final class UserManagementPageTest extends TestCase
{
    use DatabaseMigrations, UsesCommittedTransferDatabase {
        UsesCommittedTransferDatabase::runDatabaseMigrations insteadof DatabaseMigrations;
    }

    private const OPERATION = 'identity.user.save';

    private const INITIAL_PASSWORD = 'ST016-Initial-password!';

    private User $actor;

    private Site $siteA;

    private Site $siteB;

    private Site $inactiveSite;

    private int $accountNumber = 0;

    protected function beforeRefreshingDatabase(): void
    {
        app(TestDatabaseGuard::class)->assertSafe();
    }

    protected function setUp(): void
    {
        parent::setUp();
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-07T04:00:00.123456Z')));
        $this->travelTo(app(Clock::class)->now());
        Queue::fake();
        $this->withoutVite();
        $this->seed(PermissionSeeder::class);
        $this->actor = $this->viewer(['identity.manage']);
        $this->siteA = Site::factory()->create(['code' => 'ST016-A', 'name' => 'Sạp Cà rốt 100% Khu_A']);
        $this->siteB = Site::factory()->create(['code' => 'ST016-B', 'name' => 'Sạp B']);
        $this->inactiveSite = Site::factory()->create(['code' => 'ST016-OFF', 'name' => 'Sạp tạm ngưng', 'is_active' => false]);
    }

    public function test_global_edit_entry_and_searchable_pickers_do_not_select_or_create_an_account_implicitly(): void
    {
        $employee = $this->employee();
        $this->get('/crm/users')->assertRedirect('/login');
        $this->getJson('/crm/users/data')->assertUnauthorized();
        $this->actingAs($this->actor, 'web');
        $this->assertSame(0, $this->actor->sites()->count());
        $this->get('/crm/users')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('Crm/Users')->where('initialFilters.user_id', null));
        $this->get('/crm/users/create')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('Crm/Users')->where('createUnavailable', true));
        $empty = $this->data();
        $this->assertNull($empty['selected']);
        $this->assertSame([], $empty['history']['rows']);
        $this->get('/crm/users/'.$employee->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('initialFilters.user_id', $employee->id));
        foreach (range(1, 20) as $n) {
            User::factory()->create(['name' => 'Người khác '.$n, 'username' => 'member.'.$n, 'email' => 'member'.$n.'@st016.example.test', 'is_active' => $n !== 20]);
        }
        $this->getJson('/crm/users/lookup?per_page=20')->assertOk()->assertJsonCount(20, 'data')->assertJsonPath('pagination.per_page', 20)->assertJsonPath('hasMore', true);
        $this->getJson('/crm/users/lookup?page=2&per_page=20')->assertOk()->assertJsonCount(2, 'data');
        foreach (['%', '_', 'Cà rốt'] as $search) {
            $this->getJson('/crm/users/lookup?'.http_build_query(['search' => $search, 'per_page' => 20]))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $employee->id);
        }
        $this->getJson('/crm/users/lookups/sites?per_page=20')->assertOk()->assertJsonCount(3, 'data');
        $this->getJson('/crm/users/lookups/sites?'.http_build_query(['selected_id' => strtoupper($this->inactiveSite->id), 'per_page' => 20]))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.is_active', false);
        $role = Role::query()->where('code', 'staff')->sole();
        $this->getJson('/crm/users/lookups/roles?'.http_build_query(['selected_id' => $role->id, 'per_page' => 20]))->assertOk()->assertJsonPath('data.0.id', $role->id);
        foreach (['/crm/users/lookup?per_page=21', '/crm/users/data?history_page[]=1', '/crm/users/data?history_page=1.5', '/crm/users/data?page=1'] as $bad) {
            $this->getJson($bad)->assertUnprocessable();
        }
        $this->getJson($this->dataUrl((string) Str::uuid()))->assertNotFound();
        $this->assertSame($employee->id, $this->data(strtoupper($employee->id))['selected']['id']);
        $this->actingAs($this->viewer(['stock.view']), 'web')->get('/crm/users')->assertForbidden();
        $this->getJson('/crm/users/lookup')->assertForbidden();
        $this->postJson('/crm/users/save-result', ['request_key' => 'missing', 'intent_proof' => 'invalid'])->assertForbidden();
        $this->assertDatabaseCount('request_results', 1);
    }

    public function test_assignment_history_keeps_original_site_arrays_and_does_not_invent_historical_roles(): void
    {
        $employee = $this->employee();
        $this->nativeEdit($employee, ['site_ids' => [$this->siteB->id], 'site_change_note' => 'Chuyển sang B'], 'st016-move-b');
        $this->nativeEdit($employee, ['site_ids' => [$this->siteA->id], 'site_change_note' => 'Trở lại A'], 'st016-move-a');
        $manager = Role::query()->where('code', 'manager')->sole();
        $this->nativeEdit($employee, ['role_ids' => [$manager->id], 'site_change_note' => null], 'st016-current-role');
        app(IdentityAdministration::class)->saveSite($this->actor, 'st016-current-label', ['code' => $this->siteA->code,
            'name' => 'Sạp A đổi tên', 'location_note' => null, 'is_active' => true, 'version' => $this->siteA->version], $this->siteA->id);
        $this->actingAs($this->actor, 'web');
        $first = $this->data($employee->id);
        $this->assertSame($employee->name, $first['selected']['name']);
        $this->assertSame([$manager->id], array_column($first['selected']['roles'], 'id'));
        $this->assertSame(['page' => 1, 'last_page' => 2, 'total' => 3, 'per_page' => 2], $first['history']['pagination']);
        $second = $this->data($employee->id, 2);
        $this->assertCount(1, $second['history']['rows']);
        $all = [...$first['history']['rows'], ...$second['history']['rows']];
        $initial = array_values(array_filter($all, fn (array $row): bool => $row['from_sites'] === []));
        $this->assertCount(1, $initial);
        $this->assertSame([$this->siteA->id], array_column($initial[0]['to_sites'], 'id'));
        $this->assertSame('Sạp A đổi tên', $initial[0]['to_sites'][0]['name']);
        $moved = array_values(array_filter($all, fn (array $row): bool => $row['note'] === 'Chuyển sang B'));
        $this->assertSame([$this->siteA->id], array_column($moved[0]['from_sites'], 'id'));
        $this->assertSame([$this->siteB->id], array_column($moved[0]['to_sites'], 'id'));
        foreach ($all as $row) {
            $this->assertSame($this->actor->id, $row['changed_by']['id']);
            foreach (['role', 'roles', 'role_ids', 'role_name', 'password', 'email'] as $key) {
                $this->assertArrayNotHasKey($key, $row);
            }
        }
        $this->assertSame(2, $this->data($employee->id, 99)['history']['pagination']['page']);
        $this->assertSafe($first);
    }

    public function test_role_set_policy_and_inactive_assignment_preservation_follow_the_native_staff_priority(): void
    {
        $employee = $this->employee();
        $staff = Role::query()->where('code', 'staff')->sole();
        $manager = Role::query()->where('code', 'manager')->sole();
        $custom = Role::factory()->create();
        $custom->permissions()->attach(Permission::query()->where('code', 'sales.create')->value('id'));
        $this->actingAs($this->actor, 'web');
        foreach ([[[$staff->id], true], [[$staff->id, $manager->id], true], [[$custom->id], true], [[$custom->id, $manager->id], false], [[], false]] as [$ids, $expected]) {
            $this->postJson('/crm/users/site-policy', ['role_ids' => $ids])->assertOk()->assertExactJson(['single_site_required' => $expected]);
        }
        $this->postJson('/crm/users/site-policy', ['role_ids' => [$staff->id, $staff->id]])->assertUnprocessable();
        $this->postJson('/crm/users/site-policy', ['role_ids' => [], 'is_active' => false])->assertUnprocessable();
        app(IdentityAdministration::class)->saveSite($this->actor, 'st016-close-site', ['code' => $this->siteA->code, 'name' => $this->siteA->name,
            'location_note' => null, 'is_active' => false, 'version' => $this->siteA->version], $this->siteA->id);
        $this->nativeEdit($employee, ['name' => 'Giữ phân công cũ ở sạp inactive'], 'st016-preserve-inactive');
        $read = $this->data($employee->id);
        $this->assertSame([$this->siteA->id], array_column($read['selected']['sites'], 'id'));
        $this->assertFalse($read['selected']['sites'][0]['is_active']);
        $before = RequestResult::query()->count();
        foreach ([[], [$this->siteA->id, $this->siteB->id], [$this->inactiveSite->id]] as $sites) {
            $this->putJson('/api/office/v1/users/'.$employee->id, $this->body($employee, ['site_ids' => $sites]), ['Idempotency-Key' => 'st016-invalid-site-'.count($sites).'-'.implode('', $sites)])->assertUnprocessable();
        }
        $this->assertSame($before, RequestResult::query()->count());
        $this->nativeEdit($employee, ['is_active' => false, 'site_ids' => [], 'site_change_note' => 'Ngừng tài khoản, bỏ phân công'], 'st016-inactive-unassign');
        $this->assertSame([], $this->data($employee->id)['selected']['sites']);
        $this->assertFalse($employee->fresh()->is_active);
        $this->assertDatabaseCount('user_site_assignment_histories', 2);
    }

    public function test_encrypted_prepare_preserves_password_spaces_and_native_hash_without_exposing_secrets_in_reads(): void
    {
        $employee = $this->employee();
        $device = $this->authFixture($employee, 'st016-password-session');
        $this->actingAs($this->actor, 'web');
        $password = '  ST016-space-password!  ';
        $before = RequestResult::query()->count();
        $prepared = $this->prepare($employee, ['name' => "  Nhân viên / Đà\u{2028}Nẵng  ", 'username' => '  Employee.Spaces  ',
            'email' => '  employee.spaces@st016.example.test  ', 'site_change_note' => '  ', 'password' => $password]);
        $this->assertCount(7, $prepared);
        $this->assertSame($password, $prepared['body']['password']);
        $this->assertSame('employee.spaces', $prepared['body']['username']);
        $this->assertSame('employee.spaces@st016.example.test', $prepared['body']['email']);
        $this->assertNull($prepared['body']['site_change_note']);
        $this->assertStringNotContainsString($password, $prepared['intent_proof']);
        $envelope = json_decode(Crypt::decryptString($prepared['intent_proof']), true, flags: JSON_THROW_ON_ERROR);
        $this->assertCount(6, $envelope);
        $this->assertSame($password, $envelope['body']['password']);
        $again = $this->prepare($employee, $prepared['body']);
        $this->assertSame($prepared['input_hash'], $again['input_hash']);
        $this->assertNotSame($prepared['intent_proof'], $again['intent_proof']);
        $headers = ['X-User-Intent-Proof' => $prepared['intent_proof']];
        $reprepared = $this->postJson('/crm/users/'.$employee->id.'/save-intent', $prepared['body'], $headers)->assertOk()->json();
        $this->assertSame($prepared['intent_proof'], $reprepared['intent_proof']);
        $this->assertSame($prepared['input_hash'], $reprepared['input_hash']);
        foreach ([['password' => 'ST016-wrong-password!'], ['name' => 'Khác ý định gốc']] as $wrong) {
            $this->postJson('/crm/users/'.$employee->id.'/save-intent', [...$prepared['body'], ...$wrong], $headers)
                ->assertConflict()->assertJsonPath('code', 'SAVE_INTENT_MISMATCH');
        }
        $this->assertSame($before, RequestResult::query()->count());
        $ack = $this->write($prepared, 'st016-space-password')->assertOk()->json();
        $this->assertSame($prepared['input_hash'], $this->claim('st016-space-password')->payload_hash);
        $this->assertTrue(Hash::check($password, $employee->fresh()->password));
        $this->assertFalse(Hash::check(trim($password), $employee->fresh()->password));
        $this->assertNotNull($device->fresh()->revoked_at);
        $this->assertSame(0, $employee->tokens()->count());
        $this->assertDatabaseMissing('sessions', ['id' => 'st016-password-session']);
        $this->assertSame(7, count($ack));
        $this->assertNull($ack['site_id']);
        $this->assertSame([$this->siteA->id], $ack['site_ids']);
        $this->assertSafe($ack, [$password]);
        $this->assertSafe($this->data($employee->id), [$password, $employee->fresh()->password]);
        $this->assertStringNotContainsString($password, AuditLog::query()->get()->toJson());
        $hash = $employee->fresh()->password;
        $withoutPassword = $this->prepare($employee, ['password' => '', 'username' => '']);
        $this->assertArrayNotHasKey('password', $withoutPassword['body']);
        $this->assertArrayNotHasKey('username', $withoutPassword['body']);
        $this->write($withoutPassword, 'st016-preserve-password')->assertOk();
        $this->assertSame($hash, $employee->fresh()->password);
        $this->assertSame('employee.spaces', $employee->fresh()->username);
        foreach (['site_id', 'password_confirmation', 'single_site_required'] as $field) {
            $this->postJson('/crm/users/'.$employee->id.'/save-intent', [...$this->body($employee), $field => null])->assertUnprocessable();
        }
    }

    public function test_native_edit_replay_stale_and_self_authorization_failures_remain_atomic(): void
    {
        $employee = $this->employee();
        $device = $this->authFixture($employee, 'st016-reassign-session');
        $this->actingAs($this->actor, 'web');
        $prepared = $this->prepare($employee, ['site_ids' => [$this->siteB->id], 'site_change_note' => 'Điều động có căn cứ']);
        $ack = $this->write($prepared, 'st016-native-edit')->assertOk()->json();
        $this->write($prepared, 'st016-native-edit')->assertOk()->assertExactJson($ack);
        $this->write($prepared, 'st016-stale-edit')->assertConflict()->assertJsonPath('code', 'VERSION_CONFLICT');
        $this->assertSame(2, $employee->fresh()->version);
        $this->assertSame(2, UserSiteAssignmentHistory::query()->where('user_id', $employee->id)->count());
        $this->assertNotNull($device->fresh()->revoked_at);
        $this->assertSame(0, $employee->tokens()->count());
        $this->assertDatabaseMissing('sessions', ['id' => 'st016-reassign-session']);
        $actorDevice = $this->authFixture($this->actor, 'st016-self-session');
        $actorVersion = $this->actor->fresh()->version;
        foreach ([['is_active' => false], ['role_ids' => []]] as $i => $changes) {
            $intent = $this->prepare($this->actor, $changes);
            $this->write($intent, 'st016-self-'.$i)->assertForbidden();
            $this->actor->refresh();
            $this->app['auth']->forgetGuards();
            $this->actingAs($this->actor, 'web');
            $this->assertTrue($this->actor->is_active);
            $this->assertSame($actorVersion, $this->actor->version);
            $this->assertSame(1, $this->actor->roles()->count());
            $this->assertNull($actorDevice->fresh()->revoked_at);
            $this->assertSame(1, $this->actor->tokens()->count());
            $this->assertDatabaseHas('sessions', ['id' => 'st016-self-session']);
            $this->assertDatabaseMissing('request_results', ['request_key' => 'st016-self-'.$i]);
        }
        $this->getJson('/api/office/v1/request-results?'.http_build_query(['operation' => self::OPERATION, 'request_key' => 'st016-native-edit', 'site_id' => $this->siteB->id]))->assertUnprocessable();
    }

    public function test_recovery_uses_opaque_actor_bound_proof_and_keeps_missing_pending_and_conflict_distinct(): void
    {
        $employee = $this->employee();
        $this->actingAs($this->actor, 'web');
        $prepared = $this->prepare($employee, ['password' => '  ST016-opaque-secret!  ']);
        $key = 'st016-pending';
        $this->recover($prepared, $key)->assertNotFound()->assertJsonPath('code', 'REQUEST_RESULT_NOT_FOUND');
        $pending = RequestResult::query()->create(['operation' => self::OPERATION, 'request_key' => $key, 'actor_user_id' => $this->actor->id,
            'site_id' => null, 'payload_hash' => $prepared['input_hash']]);
        $this->recover($prepared, $key)->assertStatus(202)->assertExactJson(['operation' => self::OPERATION, 'request_key' => $key, 'site_id' => null, 'status' => 'PROCESSING']);
        $pending->forceFill(['payload_hash' => str_repeat('a', 64)])->save();
        $this->recover($prepared, $key)->assertConflict()->assertJsonPath('code', 'REQUEST_KEY_CONFLICT');
        $pending->forceFill(['payload_hash' => $prepared['input_hash']])->save();
        $proof = $prepared['intent_proof'];
        $tampered = substr_replace($proof, $proof[30] === 'A' ? 'B' : 'A', 30, 1);
        $this->postJson('/crm/users/save-result', ['request_key' => $key, 'intent_proof' => $tampered])->assertUnprocessable()->assertJsonPath('code', 'SAVE_INTENT_INVALID');
        $envelope = json_decode(Crypt::decryptString($proof), true, flags: JSON_THROW_ON_ERROR);
        $envelope['body']['name'] .= ' sai hash';
        $this->postJson('/crm/users/save-result', ['request_key' => $key, 'intent_proof' => Crypt::encryptString(json_encode($envelope, JSON_THROW_ON_ERROR))])
            ->assertUnprocessable()->assertJsonPath('code', 'SAVE_INTENT_INVALID');
        $this->actingAs($this->viewer(['identity.manage']), 'web');
        $this->recover($prepared, $key)->assertUnprocessable()->assertJsonPath('code', 'SAVE_INTENT_INVALID');
        $this->actingAs($this->actor, 'web');
        $this->postJson('/crm/users/save-result', ['request_key' => $key, 'intent_proof' => $proof, 'site_id' => null])->assertUnprocessable();
        $pending->forceFill(['result_reference' => $employee->id])->save();
        $this->recover($prepared, $key)->assertNotFound();
        $this->actor->roles()->detach();
        $this->postJson('/crm/users/save-result', ['request_key' => $key, 'intent_proof' => 'invalid'])->assertForbidden();
        $this->assertSame(1, $employee->fresh()->version);
    }

    public function test_original_safe_ack_survives_later_password_and_role_changes_and_corrupt_audits_fail_closed(): void
    {
        $employee = $this->employee();
        $this->actingAs($this->actor, 'web');
        $secret = '  ST016-original-secret!  ';
        $prepared = $this->prepare($employee, ['password' => $secret, 'site_change_note' => 'Giữ A theo quyết định gốc']);
        $ack = $this->write($prepared, 'st016-original')->assertOk()->json();
        $manager = Role::query()->where('code', 'manager')->sole();
        $this->nativeEdit($employee, ['role_ids' => [$manager->id], 'site_ids' => [$this->siteB->id, $this->siteA->id], 'name' => 'Thông tin mới',
            'password' => 'ST016-later-password!', 'site_change_note' => 'Phân công nhiều sạp hiện tại'], 'st016-later');
        $staff = Role::query()->where('code', 'staff')->sole();
        app(IdentityAdministration::class)->saveRole($this->actor, 'st016-change-role-policy', ['code' => 'former-staff', 'name' => 'Vai trò đã đổi', 'permission_ids' => [], 'version' => $staff->version], $staff->id);
        $this->recover($prepared, 'st016-original')->assertOk()->assertExactJson($ack);
        $this->assertTrue($ack['single_site_required']);
        $this->assertSame([$this->siteA->id], $ack['site_ids']);
        $this->assertNull($ack['site_id']);
        $this->assertFalse($this->data($employee->id)['selected']['single_site_required']);
        $this->assertSafe($this->recover($prepared, 'st016-original')->assertOk()->json(), [$secret, $prepared['intent_proof']]);
        $claim = $this->claim('st016-original');
        $payload = $claim->result_payload;
        $this->assertSame($this->siteA->id, $payload['site_id']);
        $claim->forceFill(['result_payload' => [...$payload, 'version' => '2']])->save();
        $this->recover($prepared, 'st016-original')->assertNotFound();
        $claim->forceFill(['result_payload' => $payload])->save();
        $audit = AuditLog::query()->where('action', 'identity.user.saved')->where('request_key', 'st016-original')->sole();
        $after = $audit->after_data;
        $this->assertSame('[REDACTED]', $after['email']);
        $this->assertArrayNotHasKey('password', $after);
        $audit->forceFill(['after_data' => [...$after, 'name' => 'Liên kết sai']])->save();
        $this->recover($prepared, 'st016-original')->assertNotFound();
        $audit->forceFill(['after_data' => $after])->save();
        $this->recover($prepared, 'st016-original')->assertOk()->assertExactJson($ack);
        $this->assertSame(3, $employee->fresh()->version);
        $this->assertFalse(Hash::check($secret, $employee->fresh()->password));
    }

    public function test_one_snapshot_and_fresh_primary_identity_authorization_cover_data_lookup_and_recovery(): void
    {
        $employee = $this->employee();
        $this->actingAs($this->actor, 'web');
        $changed = false;
        DB::listen(function (QueryExecuted $event) use ($employee, &$changed): void {
            if (! $changed && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `users`')) {
                $changed = true;
                $this->nativeEdit($employee, ['name' => 'Tên sau snapshot'], 'st016-during-snapshot');
            }
        });
        $first = $this->data($employee->id);
        $this->assertTrue($changed);
        $this->assertNotSame('Tên sau snapshot', $first['selected']['name']);
        $this->assertSame('Tên sau snapshot', $this->data($employee->id)['selected']['name']);
        $role = $this->actor->roles()->sole();
        $identity = Permission::query()->where('code', 'identity.manage')->value('id');
        $revoke = true;
        DB::listen(function (QueryExecuted $event) use ($role, $identity, &$revoke): void {
            if ($revoke && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `users`')) {
                $revoke = false;
                $role->permissions()->detach($identity);
            }
        });
        $this->getJson($this->dataUrl($employee->id))->assertForbidden();
        $role->permissions()->attach($identity);
        $lookupRevoked = false;
        DB::listen(function (QueryExecuted $event) use ($role, $identity, &$lookupRevoked): void {
            if (! $lookupRevoked && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `roles`')) {
                $lookupRevoked = true;
                $role->permissions()->detach($identity);
            }
        });
        $this->getJson('/crm/users/lookups/roles?per_page=20')->assertForbidden();
        $this->assertTrue($lookupRevoked);
        $role->permissions()->attach($identity);
        $prepared = $this->prepare($employee, ['site_change_note' => 'Mốc phục hồi có kiểm quyền']);
        $this->write($prepared, 'st016-fresh-result')->assertOk();
        $resultRevoked = false;
        DB::listen(function (QueryExecuted $event) use ($role, $identity, &$resultRevoked): void {
            if (! $resultRevoked && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `request_results`')) {
                $resultRevoked = true;
                $role->permissions()->detach($identity);
            }
        });
        $this->recover($prepared, 'st016-fresh-result')->assertForbidden();
        $this->assertTrue($resultRevoked);
    }

    /** @param list<string> $permissions */
    private function viewer(array $permissions): User
    {
        $role = Role::factory()->create();
        $role->permissions()->sync(Permission::query()->whereIn('code', $permissions)->pluck('id'));
        $number = ++$this->accountNumber;
        $user = User::factory()->create(['name' => 'Quản trị '.$number, 'username' => 'st016.admin.'.$number, 'email' => 'admin'.$number.'@st016.example.test']);
        $user->roles()->attach($role);

        return $user;
    }

    private function employee(): User
    {
        $staff = Role::query()->where('code', 'staff')->sole();
        $created = app(IdentityAdministration::class)->saveUser($this->actor, 'st016-fixture-create', ['name' => 'Nhân viên Cà rốt 100% Khu_A',
            'username' => 'employee.one', 'email' => 'employee.one@st016.example.test', 'password' => self::INITIAL_PASSWORD,
            'is_active' => true, 'role_ids' => [$staff->id], 'site_ids' => [$this->siteA->id], 'site_change_note' => 'Phân công ban đầu vào A']);

        return User::query()->findOrFail($created['document_id']);
    }

    /** @param array<string,mixed> $changes @return array<string,mixed> */
    private function body(User $user, array $changes = []): array
    {
        $current = $user->fresh();

        return [...['name' => $current->name, 'email' => $current->email, 'username' => $current->username, 'is_active' => $current->is_active,
            'role_ids' => $current->roles()->pluck('roles.id')->sort()->values()->all(), 'site_ids' => $current->sites()->pluck('sites.id')->sort()->values()->all(),
            'site_change_note' => null, 'version' => $current->version], ...$changes];
    }

    /** @param array<string,mixed> $changes @return array<string,mixed> */
    private function nativeEdit(User $user, array $changes, string $key): array
    {
        return app(IdentityAdministration::class)->saveUser($this->actor, $key, $this->body($user, $changes), $user->id);
    }

    /** @param array<string,mixed> $changes @return array<string,mixed> */
    private function prepare(User $user, array $changes = []): array
    {
        return $this->postJson('/crm/users/'.$user->id.'/save-intent', $this->body($user, $changes))->assertOk()->json();
    }

    /** @param array<string,mixed> $prepared */
    private function write(array $prepared, string $key): TestResponse
    {
        return $this->putJson('/api/office/v1/users/'.$prepared['target_id'], $prepared['body'], ['Idempotency-Key' => $key]);
    }

    /** @param array<string,mixed> $prepared */
    private function recover(array $prepared, string $key): TestResponse
    {
        return $this->postJson('/crm/users/save-result', ['request_key' => $key, 'intent_proof' => $prepared['intent_proof']]);
    }

    private function dataUrl(?string $id = null, int $page = 1): string
    {
        return '/crm/users/data?'.http_build_query(['user_id' => $id, 'history_page' => $page]);
    }

    /** @return array<string,mixed> */
    private function data(?string $id = null, int $page = 1): array
    {
        return $this->getJson($this->dataUrl($id, $page))->assertOk()->json();
    }

    private function claim(string $key): RequestResult
    {
        return RequestResult::query()->where('operation', self::OPERATION)->where('request_key', $key)->where('actor_user_id', $this->actor->id)->sole();
    }

    private function authFixture(User $user, string $session): AuthDevice
    {
        $expiry = app(Clock::class)->now()->modify('+30 days');
        $token = $user->createToken('ST016 test device', ['*'], $expiry);
        $device = $user->authDevices()->create(['token_id' => $token->accessToken->id, 'name' => 'ST016 test device', 'platform' => 'android', 'expires_at' => $expiry]);
        DB::table('sessions')->insert(['id' => $session, 'user_id' => $user->id, 'payload' => base64_encode(serialize([])), 'last_activity' => app(Clock::class)->now()->getTimestamp()]);

        return $device;
    }

    /** @param array<array-key,mixed> $data @param list<string> $secrets */
    private function assertSafe(array $data, array $secrets = []): void
    {
        foreach ($data as $key => $value) {
            $this->assertNotContains($key, ['password', 'password_hash', 'remember_token', 'tokens', 'sessions', 'devices', 'intent_proof', 'input_hash']);
            if (is_array($value)) {
                $this->assertSafe($value);
            }
        }
        $encoded = json_encode($data, JSON_THROW_ON_ERROR);
        foreach ($secrets as $secret) {
            $this->assertStringNotContainsString($secret, $encoded);
        }
    }
}
