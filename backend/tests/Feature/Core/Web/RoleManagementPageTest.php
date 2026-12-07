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
use App\Modules\Identity\IdentityAdministration;
use App\Support\Clock\Clock;
use App\Support\Commands\CanonicalPayload;
use App\Support\Database\TestDatabaseGuard;
use Database\Seeders\PermissionSeeder;
use DateTimeImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Support\UsesCommittedTransferDatabase;
use Tests\Unit\Shared\FrozenClock;

/** ST017 reads the complete permission matrix and uses only the existing native role writer. */
final class RoleManagementPageTest extends TestCase
{
    use DatabaseMigrations, UsesCommittedTransferDatabase {
        UsesCommittedTransferDatabase::runDatabaseMigrations insteadof DatabaseMigrations;
    }

    private const OPERATION = 'identity.role.save';

    private User $actor;

    protected function beforeRefreshingDatabase(): void
    {
        app(TestDatabaseGuard::class)->assertSafe();
    }

    protected function setUp(): void
    {
        parent::setUp();
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-07T05:00:00.123456Z')));
        $this->travelTo(app(Clock::class)->now());
        Queue::fake();
        $this->withoutVite();
        $this->seed(PermissionSeeder::class);
        $this->actor = $this->viewer(['identity.manage']);
    }

    public function test_global_identity_entry_is_independent_of_site_assignments_and_does_not_select_or_create_a_role(): void
    {
        $target = Role::query()->where('code', 'leader')->sole();
        $before = Role::query()->count();
        $this->get('/crm/roles')->assertRedirect('/login');
        $this->getJson('/crm/roles/data')->assertUnauthorized();
        $this->actingAs($this->actor, 'web');
        $this->assertSame(0, $this->actor->sites()->count());
        $this->get('/crm/roles')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Crm/Roles')->where('user.id', $this->actor->id)
            ->where('initialFilters.role_id', null)->where('isCreate', false));
        $this->get('/crm/roles/create')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Crm/Roles')->where('initialFilters.role_id', null)->where('isCreate', true));
        $this->get('/crm/roles/'.$target->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Crm/Roles')->where('initialFilters.role_id', $target->id)->where('isCreate', false));
        $this->assertNull($this->data()['selected']);
        $this->assertSame($target->id, $this->data(['role_id' => $target->id])['selected']['id']);
        $this->assertSame($target->id, $this->data(['role_id' => strtoupper($target->id)])['selected']['id']);
        $this->getJson($this->dataUrl(['role_id' => (string) Str::uuid()]))->assertNotFound();
        foreach ([['role_id' => 'bad'], ['page' => 1], ['search' => 'manager'], ['site_id' => (string) Str::uuid()]] as $bad) {
            $this->getJson($this->dataUrl($bad))->assertUnprocessable();
        }
        $this->assertSame($before, Role::query()->count());
        $this->assertDatabaseCount('request_results', 0);
        $this->assertDatabaseCount('audit_logs', 0);

        $staff = User::factory()->create();
        $staff->roles()->attach(Role::query()->where('code', 'staff')->sole());
        $this->actingAs($staff, 'web')->get('/crm/roles')->assertForbidden();
        $this->getJson('/crm/roles/data?unknown=1')->assertForbidden();
        $this->getJson('/crm/roles/lookup?per_page=20')->assertForbidden();
        $this->postJson('/crm/roles/save-intent', $this->intentInput())->assertForbidden();
        $this->getJson($this->recoveryUrl('missing', str_repeat('a', 64)))->assertForbidden();
        $namedManager = $this->viewer([]);
        $namedManager->roles()->sole()->forceFill(['name' => 'Admin quản lý theo tên'])->save();
        $this->actingAs($namedManager, 'web')->get('/crm/roles')->assertForbidden();
        $this->actor->forceFill(['is_active' => false])->save();
        $this->actingAs($this->actor, 'web')->getJson('/crm/roles/data')->assertForbidden();
    }

    public function test_complete_catalog_keeps_disabled_and_unknown_permissions_and_lookup_is_literal_bounded_and_private(): void
    {
        $this->actingAs($this->actor, 'web');
        $data = $this->data();
        $this->assertSame(55, $data['catalog']['total']);
        $this->assertSame(6, $data['catalog']['global_count']);
        $this->assertSame(49, $data['catalog']['site_count']);
        $groups = $data['catalog']['groups'];
        $this->assertSame(['administration', 'inventory', 'sales', 'finance'], array_column($groups, 'id'));
        $this->assertSame([12, 17, 9, 17], array_map(fn (array $group): int => count($group['permissions']), $groups));
        $this->assertSame(['catalog.manage', 'suppliers.manage', 'customers.manage', 'identity.manage', 'stock.market.view', 'periods.manage'],
            array_slice(array_column($groups[0]['permissions'], 'code'), 0, 6));
        $catalog = $this->catalogRows($data);
        $this->assertCount(55, array_unique(array_column($catalog, 'id')));
        foreach ($catalog as $permission) {
            $stored = Permission::query()->findOrFail($permission['id']);
            $this->assertSame($stored->code, $permission['code']);
            $this->assertSame($stored->name, $permission['name']);
            $this->assertSame((bool) $stored->is_site_scoped, $permission['is_site_scoped']);
            $disabled = in_array($stored->code, ['transfers.create', 'transfers.receive', 'transfers.reconcile'], true);
            $this->assertSame($disabled, $permission['disabled']);
            $this->assertSame($disabled ? 'Ngừng sử dụng' : null, $permission['disabled_reason']);
        }
        $unknown = Permission::factory()->create(['code' => 'custom.audit', 'name' => 'Quyền riêng có thật', 'is_site_scoped' => false]);
        $target = Role::factory()->create(['code' => 'st017-literal', 'name' => 'Vai trò Cà rốt 100% Khu_A']);
        $ids = [...$this->permissionIds(['stock.view', 'transfers.create', 'transfers.receive', 'transfers.reconcile']), $unknown->id];
        $target->permissions()->attach($ids);
        $member = User::factory()->create(['name' => 'PRIVATE MEMBER NOT A ROSTER']);
        $inactive = User::factory()->create(['is_active' => false]);
        $member->roles()->attach($target);
        $inactive->roles()->attach($target);
        $selected = $this->data(['role_id' => $target->id]);
        sort($ids, SORT_STRING);
        $this->assertSame($ids, $selected['selected']['permission_ids']);
        $this->assertSame(2, $selected['selected']['users_count']);
        $this->assertSame(56, $selected['catalog']['total']);
        $this->assertSame('other', $selected['catalog']['groups'][4]['id']);
        $this->assertSame([$unknown->id], array_column($selected['catalog']['groups'][4]['permissions'], 'id'));
        $this->assertStringNotContainsString($member->name, json_encode($selected, JSON_THROW_ON_ERROR));
        $saved = $this->prepare(['code' => $target->code, 'name' => 'Giữ toàn bộ ID đã chọn', 'permission_ids' => $ids, 'version' => $target->fresh()->version], 'update', $target->id);
        $this->write($saved, 'st017-preserve-disabled')->assertOk();
        $this->assertSame($ids, $target->permissions()->orderBy('permissions.id')->pluck('permissions.id')->all());

        foreach (['%', '_', 'Cà rốt'] as $search) {
            // The original literal name is kept on another genuine catalog record.
            $literal = Role::query()->firstOrCreate(['code' => 'st017-search'], ['name' => 'Vai trò Cà rốt 100% Khu_A', 'version' => 1]);
            $lookup = $this->getJson('/crm/roles/lookup?'.http_build_query(['search' => $search, 'per_page' => 20]))->assertOk()->json();
            $this->assertSame(1, $lookup['pagination']['total']);
            $this->assertSame($literal->id, $lookup['data'][0]['id']);
            $this->assertSame($literal->name, $lookup['data'][0]['label']);
        }
        foreach (range(1, 21) as $number) {
            Role::factory()->create(['code' => 'st017-page-'.str_pad((string) $number, 2, '0', STR_PAD_LEFT)]);
        }
        $first = $this->getJson('/crm/roles/lookup?search=st017-page-&per_page=20')->assertOk()->json();
        $second = $this->getJson('/crm/roles/lookup?search=st017-page-&page=2&per_page=20')->assertOk()->json();
        $this->assertCount(20, $first['data']);
        $this->assertTrue($first['hasMore']);
        $this->assertSame(21, $second['pagination']['total']);
        $this->assertCount(1, $second['data']);
        $this->assertFalse($second['hasMore']);
        $this->getJson('/crm/roles/lookup?'.http_build_query(['selected_id' => strtoupper($target->id), 'per_page' => 20]))
            ->assertOk()->assertJsonPath('data.0.id', $target->id);
        foreach ([['page' => 0], ['page' => 1000001], ['per_page' => 21], ['unknown' => 1]] as $bad) {
            $this->getJson('/crm/roles/lookup?'.http_build_query($bad))->assertUnprocessable();
        }
    }

    public function test_readonly_prepare_normalizes_full_safe_intent_and_keeps_native_validation_and_hash_binding(): void
    {
        $this->actingAs($this->actor, 'web');
        $ids = $this->permissionIds(['stock.view', 'sales.view']);
        $rolesBefore = Role::query()->count();
        $intent = $this->prepare(['code' => '  KE_TOAN_CHO  ', 'name' => "  Kế toán / Chợ\u{2028}A\u{2029}B  ",
            'permission_ids' => [strtoupper($ids[1]), strtoupper($ids[0])]]);
        $expected = ['code' => 'ke_toan_cho', 'name' => "Kế toán / Chợ\u{2028}A\u{2029}B", 'permission_ids' => $ids];
        $this->assertSame($expected, $intent['body']);
        $this->assertSame($this->actor->id, $intent['actor_id']);
        $this->assertSame(self::OPERATION, $intent['operation']);
        $this->assertSame($this->nativeHash(null, $expected), $intent['input_hash']);
        $this->assertSame($rolesBefore, Role::query()->count());
        $this->assertDatabaseCount('request_results', 0);
        $this->assertDatabaseCount('audit_logs', 0);
        $created = $this->write($intent, 'st017-canonical')->assertOk()->json();
        $this->assertSame($intent['input_hash'], $this->claim('st017-canonical')->payload_hash);
        $id = $created['document_id'];
        $update = $this->prepare(['code' => 'KE_TOAN_CHO', 'permission_ids' => [], 'version' => 1], 'update', strtoupper($id));
        $this->assertSame($id, $update['target_id']);
        $this->assertSame(1, $update['body']['version']);
        $this->assertSame([], $update['body']['permission_ids']);
        $missing = $this->intentInput();
        unset($missing['body']['permission_ids']);
        $bad = [
            [...$this->intentInput(), 'schema' => '1'], [...$this->intentInput(), 'site_id' => null],
            $this->intentInput(['description' => 'Không có trường này']), $this->intentInput(['is_active' => true]),
            $this->intentInput(['code' => 'Vai trò có dấu']), $this->intentInput(['version' => 1]),
            $this->intentInput(['permission_ids' => [$ids[0], strtoupper($ids[0])]]),
            $this->intentInput(['permission_ids' => ['named' => $ids[0]]]),
            $this->intentInput(['permission_ids' => [(string) Str::uuid()]]), $missing,
        ];
        foreach ($bad as $body) {
            $this->postJson('/crm/roles/save-intent', $body)->assertUnprocessable();
        }
        foreach (['1', true, 0, 4294967296] as $version) {
            $this->postJson('/crm/roles/save-intent', $this->intentInput(['version' => $version], 'update', $id))->assertUnprocessable();
        }
        $this->assertDatabaseCount('request_results', 1);
        $this->assertDatabaseCount('audit_logs', 2);
    }

    public function test_cookie_native_create_and_edit_replay_before_unique_and_version_checks_without_business_ledger_writes(): void
    {
        $this->actingAs($this->actor, 'web');
        $before = Role::query()->count();
        $ids = $this->permissionIds(['stock.view', 'sales.view']);
        $create = $this->prepare(['permission_ids' => $ids]);
        $first = $this->write($create, 'st017-create')->assertOk()->json();
        $this->assertEqualsCanonicalizing(['document_id', 'version', 'operation', 'request_key', 'site_id'], array_keys($first));
        $this->assertSame(1, $first['version']);
        $this->assertSame(self::OPERATION, $first['operation']);
        $this->assertNull($first['site_id']);
        $role = Role::query()->findOrFail($first['document_id']);
        $remaining = $this->permissionIds(['stock.view']);
        $edit = $this->prepare(['name' => 'Vai trò đã sửa', 'permission_ids' => $remaining, 'version' => 1], 'update', $role->id);
        $second = $this->write($edit, 'st017-edit')->assertOk()->json();
        $this->assertSame(2, $second['version']);
        $this->write($create, 'st017-create')->assertOk()->assertExactJson($first);
        $this->write($edit, 'st017-edit')->assertOk()->assertExactJson($second);
        $this->write($edit, 'st017-stale')->assertConflict()->assertJsonPath('code', 'VERSION_CONFLICT');
        $this->write([...$edit, 'body' => [...$edit['body'], 'name' => 'Ý định khác']], 'st017-edit')
            ->assertConflict()->assertJsonPath('code', 'REQUEST_KEY_CONFLICT');
        $this->assertSame('Vai trò đã sửa', $role->fresh()->name);
        $this->assertSame($remaining, $role->permissions()->pluck('permissions.id')->all());
        $this->putJson('/api/office/v1/roles/'.$role->id, [...$edit['body'], 'version' => 2, 'permission_ids' => [$remaining[0], $remaining[0]]], ['Idempotency-Key' => 'st017-native-duplicate'])
            ->assertUnprocessable();
        $this->assertSame($before + 1, Role::query()->count());
        $this->assertSame(2, $role->fresh()->version);
        $this->assertDatabaseCount('request_results', 2);
        $this->assertDatabaseCount('audit_logs', 4);
        foreach (['stock_events', 'stock_movements', 'stock_balances', 'cash_events', 'sales', 'receivable_entries', 'user_site_assignment_histories'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->getJson('/api/office/v1/request-results?'.http_build_query(['operation' => self::OPERATION, 'request_key' => 'st017-create']))->assertUnprocessable();
    }

    public function test_native_permission_removal_revokes_all_members_but_additions_and_self_loss_keep_exact_atomic_boundaries(): void
    {
        $site = Site::factory()->create();
        $target = Role::factory()->create(['code' => 'st017-members', 'name' => 'Vai trò thành viên']);
        $original = $this->permissionIds(['stock.view', 'sales.view']);
        $target->permissions()->attach($original);
        $member = $this->viewer(['sales.view']);
        $member->roles()->attach($target);
        $member->sites()->attach($site);
        $inactive = User::factory()->create(['is_active' => false]);
        $inactive->roles()->attach($target);
        $unrelated = $this->viewer(['stock.view']);
        $devices = [$this->authFixture($member, 'st017-member'), $this->authFixture($inactive, 'st017-inactive')];
        $untouched = $this->authFixture($unrelated, 'st017-unrelated');
        $memberVersion = $member->fresh()->version;
        $inactiveVersion = $inactive->fresh()->version;
        $this->actingAs($this->actor, 'web');
        $added = $this->permissionIds(['stock.view', 'sales.view', 'catalog.view']);
        $this->write($this->prepare(['code' => $target->code, 'permission_ids' => $added, 'version' => 1], 'update', $target->id), 'st017-add-permission')->assertOk();
        $this->write($this->prepare(['code' => $target->code, 'name' => 'Đổi nhãn không bớt quyền', 'permission_ids' => $added, 'version' => 2], 'update', $target->id), 'st017-label-only')->assertOk();
        foreach ($devices as $device) {
            $this->assertNull($device->fresh()->revoked_at);
            $this->assertNotNull($device->fresh()->token_id);
        }
        $this->assertDatabaseHas('sessions', ['id' => 'st017-member']);
        $this->assertDatabaseHas('sessions', ['id' => 'st017-inactive']);
        $kept = $this->permissionIds(['stock.view', 'catalog.view']);
        $removal = $this->prepare(['code' => $target->code, 'permission_ids' => $kept, 'version' => 3], 'update', $target->id);
        $this->write($removal, 'st017-remove-permission')->assertOk();
        foreach ($devices as $device) {
            $this->assertNotNull($device->fresh()->revoked_at);
            $this->assertNull($device->fresh()->token_id);
        }
        $this->assertDatabaseMissing('sessions', ['id' => 'st017-member']);
        $this->assertDatabaseMissing('sessions', ['id' => 'st017-inactive']);
        $this->assertSame(0, $member->tokens()->count());
        $this->assertSame(0, $inactive->tokens()->count());
        $this->assertTrue($member->roles()->whereHas('permissions', fn ($q) => $q->where('code', 'sales.view'))->exists(), 'Another role still grants the removed permission; native revocation is nevertheless required.');
        $this->assertSame([$site->id], $member->sites()->pluck('sites.id')->all());
        $this->assertSame($memberVersion, $member->fresh()->version);
        $this->assertSame($inactiveVersion, $inactive->fresh()->version);
        $this->assertFalse($inactive->fresh()->is_active);
        $this->assertNull($untouched->fresh()->revoked_at);
        $this->assertSame(1, $unrelated->tokens()->count());
        $this->assertDatabaseHas('sessions', ['id' => 'st017-unrelated']);

        $actorRole = $this->actor->roles()->sole();
        $actorVersion = $actorRole->fresh()->version;
        $actorDevice = $this->authFixture($this->actor, 'st017-self');
        $self = $this->prepare(['code' => $actorRole->code, 'permission_ids' => [], 'version' => $actorVersion], 'update', $actorRole->id);
        $this->write($self, 'st017-self-loss')->assertForbidden();
        $this->assertSame($actorVersion, $actorRole->fresh()->version);
        $this->assertSame($this->permissionIds(['identity.manage']), $actorRole->permissions()->pluck('permissions.id')->all());
        $this->assertNull($actorDevice->fresh()->revoked_at);
        $this->assertNotNull($actorDevice->fresh()->token_id);
        $this->assertDatabaseHas('sessions', ['id' => 'st017-self']);
        $this->assertDatabaseCount('request_results', 3);
        $this->assertDatabaseCount('audit_logs', 6);
        $this->actor->load('roles.permissions');
        $actorRole->permissions()->detach();
        $this->write($removal, 'st017-remove-permission')->assertForbidden();
        $this->assertDatabaseCount('request_results', 3);
    }

    public function test_owned_global_recovery_distinguishes_missing_pending_conflicting_and_malformed_requests(): void
    {
        $this->actingAs($this->actor, 'web');
        $intent = $this->prepare();
        $query = $this->recoveryQuery('st017-pending', $intent['input_hash']);
        $url = '/crm/roles/save-result?'.http_build_query($query);
        $this->getJson($url)->assertNotFound()->assertJsonPath('code', 'REQUEST_RESULT_NOT_FOUND');
        RequestResult::query()->create(['operation' => self::OPERATION, 'request_key' => 'st017-pending', 'actor_user_id' => $this->actor->id,
            'site_id' => null, 'payload_hash' => $intent['input_hash']]);
        $this->getJson($url)->assertStatus(202)->assertExactJson([
            'operation' => self::OPERATION, 'request_key' => 'st017-pending', 'site_id' => null, 'status' => 'PROCESSING']);
        $this->getJson('/crm/roles/save-result?'.http_build_query([...$query, 'expected_input_hash' => str_repeat('b', 64)]))
            ->assertConflict()->assertJsonPath('code', 'REQUEST_KEY_CONFLICT');
        $this->actingAs($this->viewer(['identity.manage']), 'web')->getJson($url)->assertNotFound();
        $this->actingAs($this->actor, 'web');
        foreach ([['site_id' => (string) Str::uuid()], ['target_id' => (string) Str::uuid()], ['expected_version' => 1], ['operation' => self::OPERATION]] as $extra) {
            $this->getJson('/crm/roles/save-result?'.http_build_query([...$query, ...$extra]))->assertUnprocessable();
        }
        $this->getJson($url.'&target_id=')->assertUnprocessable();
        $this->claim('st017-pending')->forceFill(['result_reference' => (string) Str::uuid()])->save();
        $this->getJson($url)->assertNotFound();
        $this->actor->roles()->sole()->permissions()->detach();
        $this->getJson($url)->assertForbidden();
    }

    public function test_original_ack_and_full_native_ordered_intent_are_proven_after_later_role_edits_and_corruption_fails_closed(): void
    {
        $this->actingAs($this->actor, 'web');
        $ids = $this->permissionIds(['stock.view', 'sales.view']);
        $create = $this->prepare(['permission_ids' => $ids]);
        $first = $this->write($create, 'st017-proof-create')->assertOk()->json();
        $id = $first['document_id'];
        // Native callers can send the same set in a different order. Its audit and hash must retain that original order.
        $nativeBody = $this->body(['name' => 'Ý định native gốc', 'permission_ids' => array_reverse($ids), 'version' => 1]);
        $second = $this->putJson('/api/office/v1/roles/'.$id, $nativeBody, ['Idempotency-Key' => 'st017-proof-edit'])->assertOk()->json();
        $hash = $this->nativeHash($id, $nativeBody);
        $this->assertSame($hash, $this->claim('st017-proof-edit')->payload_hash);
        $this->write($this->prepare(['name' => 'Dữ liệu hiện tại khác', 'permission_ids' => [], 'version' => 2], 'update', $id), 'st017-proof-later')->assertOk();
        $url = $this->recoveryUrl('st017-proof-edit', $hash, 'update', $id, 1);
        $this->getJson($url)->assertOk()->assertExactJson($second);
        $this->getJson($this->recoveryUrl('st017-proof-edit', $hash, 'update', strtoupper($id), 1))->assertOk()->assertExactJson($second);
        $this->assertSame(3, Role::query()->findOrFail($id)->version);
        $this->assertSame([], Role::query()->findOrFail($id)->permissions()->pluck('permissions.id')->all());
        $claim = $this->claim('st017-proof-edit');
        $original = $claim->result_payload;
        foreach ([[...$original, 'version' => '2'], [...$original, 'version' => 2.5], [...$original, 'extra' => true]] as $invalid) {
            $claim->forceFill(['result_payload' => $invalid])->save();
            $this->getJson($url)->assertNotFound();
        }
        $claim->forceFill(['result_payload' => $original])->save();
        $audit = AuditLog::query()->where('action', 'identity.role.saved')->where('request_key', 'st017-proof-edit')->sole();
        $after = $audit->after_data;
        $this->assertSame(array_reverse($ids), $after['permission_ids']);
        foreach ([[...$after, 'permission_ids' => $ids], [...$after, 'name' => 'Sai ý định'], [...$after, 'version' => 2.5]] as $invalid) {
            $audit->forceFill(['after_data' => $invalid])->save();
            $this->getJson($url)->assertNotFound();
        }
        $audit->forceFill(['after_data' => $after])->save();
        $this->getJson($url)->assertOk()->assertExactJson($second);
        $this->getJson($this->recoveryUrl('st017-proof-edit', $hash, 'update', (string) Str::uuid(), 1))->assertNotFound();
        $this->getJson($this->recoveryUrl('st017-proof-edit', $hash, 'update', $id, 2))->assertNotFound();
        $created = AuditLog::query()->where('action', 'identity.role.saved')->where('request_key', 'st017-proof-create')->sole();
        $this->assertEquals(['code' => null, 'name' => null, 'version' => null, 'permission_ids' => []], $created->before_data);
        $this->getJson($this->recoveryUrl('st017-proof-create', $create['input_hash']))->assertOk()->assertExactJson($first);
        $this->assertDatabaseCount('request_results', 3);
        $this->assertDatabaseCount('audit_logs', 6);
    }

    public function test_one_snapshot_and_fresh_primary_authorization_cover_matrix_lookup_and_every_recovery_outcome(): void
    {
        $target = Role::factory()->create(['code' => 'st017-snapshot', 'name' => 'Trước snapshot']);
        $beforeIds = $this->permissionIds(['stock.view']);
        $target->permissions()->attach($beforeIds);
        $afterIds = $this->permissionIds(['stock.view', 'sales.view']);
        $this->actingAs($this->actor, 'web');
        $updated = false;
        DB::listen(function (QueryExecuted $event) use ($target, $afterIds, &$updated): void {
            if (! $updated && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `roles`')) {
                $updated = true;
                app(IdentityAdministration::class)->saveRole($this->actor, 'st017-during-snapshot', $this->body([
                    'code' => $target->code, 'name' => 'Sau snapshot', 'permission_ids' => $afterIds, 'version' => 1]), $target->id);
            }
        });
        $first = $this->data(['role_id' => $target->id]);
        $this->assertTrue($updated);
        $this->assertSame('Trước snapshot', $first['selected']['name']);
        $this->assertSame(1, $first['selected']['version']);
        $this->assertSame($beforeIds, $first['selected']['permission_ids']);
        $second = $this->data(['role_id' => $target->id]);
        $this->assertSame('Sau snapshot', $second['selected']['name']);
        $this->assertSame(2, $second['selected']['version']);
        $this->assertSame($afterIds, $second['selected']['permission_ids']);
        $actorRole = $this->actor->roles()->sole();
        $identity = $this->permissionIds(['identity.manage'])[0];
        $matrixRevoked = false;
        DB::listen(function (QueryExecuted $event) use ($actorRole, $identity, &$matrixRevoked): void {
            if (! $matrixRevoked && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `permissions`')) {
                $matrixRevoked = true;
                $actorRole->permissions()->detach($identity);
            }
        });
        $this->getJson($this->dataUrl(['role_id' => $target->id]))->assertForbidden();
        $this->assertTrue($matrixRevoked);
        $actorRole->permissions()->attach($identity);
        $lookupRevoked = false;
        DB::listen(function (QueryExecuted $event) use ($actorRole, $identity, &$lookupRevoked): void {
            if (! $lookupRevoked && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `roles`')) {
                $lookupRevoked = true;
                $actorRole->permissions()->detach($identity);
            }
        });
        $this->getJson('/crm/roles/lookup?per_page=20')->assertForbidden();
        $this->assertTrue($lookupRevoked);
        $actorRole->permissions()->attach($identity);
        $intent = $this->prepare(['code' => 'st017-current-recovery']);
        $this->write($intent, 'st017-current-recovery')->assertOk();
        $completedRevoked = false;
        DB::listen(function (QueryExecuted $event) use ($actorRole, $identity, &$completedRevoked): void {
            if (! $completedRevoked && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `request_results`')) {
                $completedRevoked = true;
                $actorRole->permissions()->detach($identity);
            }
        });
        $this->getJson($this->recoveryUrl('st017-current-recovery', $intent['input_hash']))->assertForbidden();
        $this->assertTrue($completedRevoked);
        $actorRole->permissions()->attach($identity);
        RequestResult::query()->create(['operation' => self::OPERATION, 'request_key' => 'st017-current-pending',
            'actor_user_id' => $this->actor->id, 'site_id' => null, 'payload_hash' => $intent['input_hash']]);
        $pendingRevoked = false;
        DB::listen(function (QueryExecuted $event) use ($actorRole, $identity, &$pendingRevoked): void {
            if (! $pendingRevoked && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `request_results`')) {
                $pendingRevoked = true;
                $actorRole->permissions()->detach($identity);
            }
        });
        $this->getJson($this->recoveryUrl('st017-current-pending', $intent['input_hash']))->assertForbidden();
        $this->assertTrue($pendingRevoked);
    }

    /** @param list<string> $permissions */
    private function viewer(array $permissions): User
    {
        $role = Role::factory()->create();
        $role->permissions()->attach($this->permissionIds($permissions));
        $user = User::factory()->create();
        $user->roles()->attach($role);

        return $user;
    }

    /** @param list<string> $codes @return list<string> */
    private function permissionIds(array $codes): array
    {
        $ids = Permission::query()->whereIn('code', $codes)->orderBy('id')->pluck('id')->all();
        $this->assertCount(count($codes), $ids, 'Every requested permission is an actual native catalog row.');

        return $ids;
    }

    /** @param array<string,mixed> $changes @return array<string,mixed> */
    private function body(array $changes = []): array
    {
        return [...['code' => 'st017-new', 'name' => 'Vai trò mới', 'permission_ids' => []], ...$changes];
    }

    /** @param array<string,mixed> $changes @return array<string,mixed> */
    private function intentInput(array $changes = [], string $mode = 'create', ?string $id = null): array
    {
        return ['schema' => 1, 'mode' => $mode, 'target_id' => $id, 'body' => $this->body($changes)];
    }

    /** @param array<string,mixed> $changes @return array<string,mixed> */
    private function prepare(array $changes = [], string $mode = 'create', ?string $id = null): array
    {
        return $this->postJson('/crm/roles/save-intent', $this->intentInput($changes, $mode, $id))->assertOk()->json();
    }

    /** @param array<string,mixed> $intent */
    private function write(array $intent, string $key): TestResponse
    {
        $headers = ['Idempotency-Key' => $key];

        return $intent['mode'] === 'create'
            ? $this->postJson('/api/office/v1/roles', $intent['body'], $headers)
            : $this->putJson('/api/office/v1/roles/'.$intent['target_id'], $intent['body'], $headers);
    }

    /** @param array<string,mixed> $filters */
    private function dataUrl(array $filters = []): string
    {
        return '/crm/roles/data?'.http_build_query($filters);
    }

    /** @param array<string,mixed> $filters @return array<string,mixed> */
    private function data(array $filters = []): array
    {
        return $this->getJson($this->dataUrl($filters))->assertOk()->json();
    }

    /** @param array<string,mixed> $data @return list<array<string,mixed>> */
    private function catalogRows(array $data): array
    {
        return array_merge(...array_column($data['catalog']['groups'], 'permissions'));
    }

    /** @param array<string,mixed> $body */
    private function nativeHash(?string $id, array $body): string
    {
        return app(CanonicalPayload::class)->hash(['site_id' => null, 'payload' => ['id' => $id, 'data' => $body]]);
    }

    private function claim(string $key): RequestResult
    {
        return RequestResult::query()->where('operation', self::OPERATION)->where('request_key', $key)->where('actor_user_id', $this->actor->id)->sole();
    }

    /** @return array<string,mixed> */
    private function recoveryQuery(string $key, string $hash, string $mode = 'create', ?string $id = null, ?int $version = null): array
    {
        return ['request_key' => $key, 'mode' => $mode, 'expected_input_hash' => $hash,
            ...($mode === 'update' ? ['target_id' => $id, 'expected_version' => $version] : [])];
    }

    private function recoveryUrl(string $key, string $hash, string $mode = 'create', ?string $id = null, ?int $version = null): string
    {
        return '/crm/roles/save-result?'.http_build_query($this->recoveryQuery($key, $hash, $mode, $id, $version));
    }

    private function authFixture(User $user, string $session): AuthDevice
    {
        $expiry = app(Clock::class)->now()->modify('+30 days');
        $token = $user->createToken('ST017 auth fixture', ['*'], $expiry);
        $device = $user->authDevices()->create(['token_id' => $token->accessToken->id, 'name' => 'ST017 device', 'platform' => 'android', 'expires_at' => $expiry]);
        DB::table('sessions')->insert(['id' => $session, 'user_id' => $user->id, 'payload' => base64_encode(serialize([])), 'last_activity' => app(Clock::class)->now()->getTimestamp()]);

        return $device;
    }
}
