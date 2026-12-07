<?php

declare(strict_types=1);

namespace Tests\Feature\Core\Web;

use App\Models\AuditLog;
use App\Models\AuthDevice;
use App\Models\OpeningBalance;
use App\Models\Permission;
use App\Models\RequestResult;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Modules\Identity\IdentityAdministration;
use App\Modules\Inventory\Actions\SaveOpeningBalance;
use App\Support\Clock\Clock;
use App\Support\Commands\CanonicalPayload;
use App\Support\Database\TestDatabaseGuard;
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

/** ST015 reads a global identity directory; its only writers are the existing Office site commands. */
final class SiteManagementPageTest extends TestCase
{
    use DatabaseMigrations, UsesCommittedTransferDatabase {
        UsesCommittedTransferDatabase::runDatabaseMigrations insteadof DatabaseMigrations;
    }

    private const OPERATION = 'identity.site.save';

    private User $actor;

    protected function beforeRefreshingDatabase(): void
    {
        app(TestDatabaseGuard::class)->assertSafe();
    }

    protected function setUp(): void
    {
        parent::setUp();
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-07T03:00:00.123456Z')));
        $this->travelTo(app(Clock::class)->now());
        Queue::fake();
        $this->withoutVite();
        $this->actor = $this->viewer(['identity.manage']);
    }

    public function test_global_identity_permission_admits_an_unassigned_manager_and_legacy_routes_use_the_scoped_page(): void
    {
        $site = Site::factory()->create(['is_active' => false]);
        $this->get('/crm/sites')->assertRedirect('/login');
        $this->getJson('/crm/sites/data')->assertUnauthorized();
        $this->actingAs($this->actor, 'web');
        $this->assertSame(0, $this->actor->sites()->count());
        $this->get('/crm/sites')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Crm/Sites')->where('user.id', $this->actor->id)->where('siteCount', 1));
        $this->get('/crm/sites/create')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Crm/Sites')->where('initialFilters.mode', 'create')->where('initialFilters.selected_id', null));
        $this->get('/crm/sites/'.$site->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Crm/Sites')->where('initialFilters.selected_id', $site->id));
        $this->assertSame($site->id, $this->data()['selected']['id']);
        $staff = $this->viewer(['stock.view']);
        $staff->roles()->sole()->forceFill(['code' => 'staff'])->save();
        $this->actingAs($staff, 'web')->get('/crm/sites')->assertForbidden();
        $this->getJson('/crm/sites/data')->assertForbidden();
        $this->postJson('/crm/sites/save-intent', $this->intentInput())->assertForbidden();
        $this->getJson($this->recoveryUrl('missing', str_repeat('a', 64)))->assertForbidden();
        $this->actingAs($this->viewer([]), 'web')->get('/crm/sites')->assertForbidden();
    }

    public function test_three_row_directory_filters_select_the_actual_page_and_mask_opening_drafts_by_their_own_grant(): void
    {
        $sites = [];
        foreach (range(1, 6) as $number) {
            $sites[] = Site::factory()->create(['code' => 'ST015-0'.$number,
                'name' => $number === 1 ? 'Sạp Cà rốt 100% Khu_A' : 'Sạp thường '.$number, 'is_active' => $number !== 6]);
        }
        $draft = $this->openingDraft($sites[0], 'ST015-OPEN-A');
        $hiddenDraft = $this->openingDraft($sites[1], 'PRIVATE-OPEN-B');
        $this->actingAs($this->actor, 'web');
        $data = $this->data();
        $this->assertSame(['page' => 1, 'last_page' => 2, 'total' => 6, 'per_page' => 3], $data['records']['pagination']);
        $this->assertSame(['ST015-01', 'ST015-02', 'ST015-03'], array_column($data['records']['rows'], 'code'));
        foreach ($data['records']['rows'] as $row) {
            $this->assertFalse($row['can_manage_opening']);
            $this->assertNull($row['opening_draft']);
            foreach (['users', 'users_count', 'manager', 'financial_mode'] as $field) {
                $this->assertArrayNotHasKey($field, $row);
            }
        }
        $this->assertStringNotContainsString($hiddenDraft['code'], json_encode($data, JSON_THROW_ON_ERROR));
        foreach (['%', '_', 'Cà rốt'] as $search) {
            $filtered = $this->data(['search' => $search]);
            $this->assertSame(1, $filtered['records']['pagination']['total']);
            $this->assertSame($sites[0]->id, $filtered['selected']['id']);
        }
        $selected = $this->data(['page' => 1, 'selected_id' => $sites[5]->id]);
        $this->assertSame(2, $selected['records']['pagination']['page']);
        $this->assertSame($sites[5]->id, $selected['selected']['id']);
        $this->assertSame($sites[5]->id, $this->data(['selected_id' => strtoupper($sites[5]->id)])['selected']['id']);
        $this->assertSame(1, $this->data(['active' => '0'])['records']['pagination']['total']);
        $this->getJson($this->dataUrl(['active' => '0', 'selected_id' => $sites[0]->id]))->assertNotFound();
        $this->getJson($this->dataUrl(['selected_id' => (string) Str::uuid()]))->assertNotFound();
        $create = $this->data(['mode' => 'create']);
        $this->assertNull($create['selected']);
        foreach ([['page' => 0], ['page' => 1000001], ['active' => 'ready'], ['site_id' => $sites[0]->id], ['mode' => 'create', 'selected_id' => $sites[0]->id]] as $bad) {
            $this->getJson($this->dataUrl($bad))->assertUnprocessable();
        }
        $openingManager = $this->viewer(['identity.manage', 'opening-balances.manage'], [$sites[0]]);
        $this->actingAs($openingManager, 'web');
        $readable = $this->data(['selected_id' => $sites[0]->id]);
        $this->assertTrue($readable['selected']['can_manage_opening']);
        $this->assertSame(['id' => $draft['id'], 'code' => $draft['code']], $readable['selected']['opening_draft']);
        $this->assertNull($this->data(['selected_id' => $sites[1]->id])['selected']['opening_draft']);
        $this->actingAs($this->viewer(['identity.manage', 'stock.view'], [$sites[0]]), 'web');
        $this->assertNull($this->data(['selected_id' => $sites[0]->id])['selected']['opening_draft']);
    }

    public function test_readonly_intent_normalizes_unicode_empty_values_and_matches_the_actual_native_command_hash(): void
    {
        $this->actingAs($this->actor, 'web');
        $input = $this->intentInput(['code' => '  ST015-UNICODE  ', 'name' => "  Sạp / Đà\u{2028}Nẵng\u{2029}Q  ", 'location_note' => " \t "]);
        $prepared = $this->postJson('/crm/sites/save-intent', $input)->assertOk()->json();
        $expected = ['code' => 'ST015-UNICODE', 'name' => "Sạp / Đà\u{2028}Nẵng\u{2029}Q", 'location_note' => null, 'is_active' => true];
        $this->assertSame($expected, $prepared['body']);
        $this->assertSame(self::OPERATION, $prepared['operation']);
        $this->assertSame($this->actor->id, $prepared['actor_id']);
        $this->assertSame(app(CanonicalPayload::class)->hash(['site_id' => null, 'payload' => ['id' => null, 'data' => $expected]]), $prepared['input_hash']);
        $this->assertDatabaseCount('sites', 0);
        $this->assertDatabaseCount('request_results', 0);
        $this->assertDatabaseCount('audit_logs', 0);
        $this->write($prepared, 'st015-unicode')->assertOk();
        $claim = $this->claim('st015-unicode');
        $this->assertNull($claim->site_id);
        $this->assertSame($prepared['input_hash'], $claim->payload_hash);
        $this->assertSame($expected['name'], Site::query()->findOrFail($claim->result_reference)->name);
        $bad = [
            [...$this->intentInput(), 'site_id' => null],
            [...$this->intentInput(), 'schema' => '1'],
            $this->intentInput(['is_active' => '1']),
            $this->intentInput(['version' => 1]),
            $this->intentInput(['opening_status' => 'READY_TO_OPERATE']),
        ];
        $missing = $this->intentInput();
        unset($missing['body']['location_note']);
        $bad[] = $missing;
        foreach ($bad as $payload) {
            $this->postJson('/crm/sites/save-intent', $payload)->assertUnprocessable();
        }
        $target = (string) $claim->result_reference;
        $normalizedUpdate = $this->postJson('/crm/sites/save-intent', $this->intentInput(['version' => 1], 'update', strtoupper($target)))
            ->assertOk()->json();
        $this->assertSame($target, $normalizedUpdate['target_id']);
        $this->assertSame(1, $normalizedUpdate['body']['version']);
        foreach (['1', true, 4294967296] as $version) {
            $this->postJson('/crm/sites/save-intent', $this->intentInput(['version' => $version], 'update', $target))->assertUnprocessable();
        }
        $this->assertDatabaseCount('request_results', 1);
        $this->assertDatabaseCount('sites', 1);
    }

    public function test_cookie_site_create_update_and_replay_keep_native_versions_and_cannot_set_opening_readiness(): void
    {
        $this->actingAs($this->actor, 'web');
        $create = $this->prepare();
        $first = $this->write($create, 'st015-create')->assertOk()->json();
        $this->assertCount(5, $first);
        $this->assertSame(1, $first['version']);
        $this->assertNull($first['site_id']);
        $site = Site::query()->findOrFail($first['document_id']);
        $this->assertSame('NOT_READY', $site->opening_status);
        $this->assertNull($site->ready_at);
        $update = $this->prepare(['name' => 'Tên mới', 'location_note' => 'Cổng phía đông', 'version' => 1], 'update', $site->id);
        $second = $this->write($update, 'st015-update')->assertOk()->json();
        $this->assertSame(2, $second['version']);
        $this->write($create, 'st015-create')->assertOk()->assertExactJson($first);
        $this->write($update, 'st015-update')->assertOk()->assertExactJson($second);
        $this->write($update, 'st015-stale')->assertConflict()->assertJsonPath('code', 'VERSION_CONFLICT');
        $this->assertSame('Tên mới', $site->fresh()->name);
        $this->assertSame('NOT_READY', $site->fresh()->opening_status);
        $this->assertDatabaseCount('sites', 1);
        $this->assertDatabaseCount('request_results', 2);
        $this->assertDatabaseCount('audit_logs', 4);
        $this->putJson('/api/office/v1/sites/'.$site->id, [...$update['body'], 'version' => 2, 'opening_status' => 'READY_TO_OPERATE'], ['Idempotency-Key' => 'st015-forged-opening'])
            ->assertUnprocessable();
        $this->assertDatabaseCount('request_results', 2);
        $this->assertSame('NOT_READY', $site->fresh()->opening_status);
        $this->getJson($this->recoveryUrl('st015-create', $create['input_hash']))->assertOk()->assertExactJson($first);
        $this->getJson('/api/office/v1/request-results?'.http_build_query(['operation' => self::OPERATION, 'request_key' => 'st015-create', 'site_id' => $site->id]))->assertUnprocessable();
    }

    public function test_deactivation_revokes_only_assigned_accounts_auth_and_preserves_opening_and_site_assignments(): void
    {
        $site = Site::factory()->create();
        $draft = $this->openingDraft($site, 'ST015-PRESERVE-DRAFT');
        $site->refresh();
        $assigned = $this->viewer(['stock.view'], [$site]);
        $unrelated = $this->viewer(['stock.view']);
        $device = $this->authFixture($assigned, 'assigned-session');
        $untouched = $this->authFixture($unrelated, 'unrelated-session');
        $openingBefore = OpeningBalance::query()->findOrFail($draft['id'])->getAttributes();
        $this->actingAs($this->actor, 'web');
        $intent = $this->prepare(['code' => $site->code, 'name' => $site->name, 'is_active' => false, 'version' => $site->version], 'update', $site->id);
        $this->write($intent, 'st015-deactivate')->assertOk()->assertJsonPath('version', 3);
        $this->assertFalse($site->fresh()->is_active);
        $this->assertSame('OPENING_IN_PROGRESS', $site->fresh()->opening_status);
        $this->assertSame($openingBefore, OpeningBalance::query()->findOrFail($draft['id'])->getAttributes());
        $this->assertSame([$site->id], $assigned->sites()->pluck('sites.id')->all());
        $this->assertTrue($assigned->fresh()->is_active);
        $this->assertNotNull($device->fresh()->revoked_at);
        $this->assertNull($device->fresh()->token_id);
        $this->assertSame(0, $assigned->tokens()->count());
        $this->assertDatabaseMissing('sessions', ['id' => 'assigned-session']);
        $this->assertNull($untouched->fresh()->revoked_at);
        $this->assertSame(1, $unrelated->tokens()->count());
        $this->assertDatabaseHas('sessions', ['id' => 'unrelated-session']);
        foreach (['stock_events', 'stock_movements', 'stock_balances', 'cash_events', 'sales', 'receivable_entries'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_global_recovery_is_owned_hash_bound_and_distinguishes_missing_pending_conflict_and_invalid_scope(): void
    {
        $this->actingAs($this->actor, 'web');
        $intent = $this->prepare();
        $query = $this->recoveryQuery('st015-pending', $intent['input_hash']);
        $this->getJson('/crm/sites/save-result?'.http_build_query($query))->assertNotFound()->assertJsonPath('code', 'REQUEST_RESULT_NOT_FOUND');
        RequestResult::query()->create(['operation' => self::OPERATION, 'request_key' => 'st015-pending', 'actor_user_id' => $this->actor->id,
            'site_id' => null, 'payload_hash' => $intent['input_hash']]);
        $this->getJson('/crm/sites/save-result?'.http_build_query($query))->assertStatus(202)->assertExactJson([
            'operation' => self::OPERATION, 'request_key' => 'st015-pending', 'site_id' => null, 'status' => 'PROCESSING']);
        $this->getJson('/crm/sites/save-result?'.http_build_query([...$query, 'expected_input_hash' => str_repeat('b', 64)]))
            ->assertConflict()->assertJsonPath('code', 'REQUEST_KEY_CONFLICT');
        $this->actingAs($this->viewer(['identity.manage']), 'web');
        $this->getJson('/crm/sites/save-result?'.http_build_query($query))->assertNotFound();
        $this->actingAs($this->actor, 'web');
        foreach ([['site_id' => (string) Str::uuid()], ['target_id' => (string) Str::uuid()], ['expected_version' => 1], ['operation' => self::OPERATION]] as $extra) {
            $this->getJson('/crm/sites/save-result?'.http_build_query([...$query, ...$extra]))->assertUnprocessable();
        }
        $this->claim('st015-pending')->forceFill(['result_reference' => (string) Str::uuid()])->save();
        $this->getJson('/crm/sites/save-result?'.http_build_query($query))->assertNotFound();
        $this->actor->roles()->detach();
        $this->getJson('/crm/sites/save-result?'.http_build_query($query))->assertForbidden();
    }

    public function test_completed_recovery_uses_original_full_intent_and_audit_binding_after_later_site_edits(): void
    {
        $this->actingAs($this->actor, 'web');
        $create = $this->prepare();
        $first = $this->write($create, 'st015-proof-create')->assertOk()->json();
        $id = $first['document_id'];
        $edit = $this->prepare(['name' => 'Bản sửa hai', 'version' => 1], 'update', $id);
        $second = $this->write($edit, 'st015-proof-edit')->assertOk()->json();
        $later = $this->prepare(['name' => 'Bản sửa ba', 'version' => 2], 'update', $id);
        $this->write($later, 'st015-proof-later')->assertOk();
        $url = $this->recoveryUrl('st015-proof-edit', $edit['input_hash'], 'update', $id, 1);
        $this->getJson($url)->assertOk()->assertExactJson($second);
        $this->getJson($this->recoveryUrl('st015-proof-edit', $edit['input_hash'], 'update', strtoupper($id), 1))->assertOk()->assertExactJson($second);
        $this->assertSame('Bản sửa ba', Site::query()->findOrFail($id)->name);
        $claim = $this->claim('st015-proof-edit');
        $originalPayload = $claim->result_payload;
        $claim->forceFill(['result_payload' => [...$originalPayload, 'version' => '2']])->save();
        $this->getJson($url)->assertNotFound();
        $claim->forceFill(['result_payload' => $originalPayload])->save();
        $audit = AuditLog::query()->where('action', 'identity.site.saved')->where('request_key', 'st015-proof-edit')->sole();
        $after = $audit->after_data;
        $audit->forceFill(['after_data' => [...$after, 'name' => 'Sai ý định gốc']])->save();
        $this->getJson($url)->assertNotFound();
        $audit->forceFill(['after_data' => $after])->save();
        $this->getJson($url)->assertOk()->assertExactJson($second);
        $this->getJson($this->recoveryUrl('st015-proof-edit', $edit['input_hash'], 'update', (string) Str::uuid(), 1))->assertNotFound();
        $this->getJson($this->recoveryUrl('st015-proof-edit', $edit['input_hash'], 'update', $id, 2))->assertNotFound();
        $this->getJson($this->recoveryUrl('st015-proof-create', $create['input_hash']))->assertOk()->assertExactJson($first);
        $createdAudit = AuditLog::query()->where('action', 'identity.site.saved')->where('request_key', 'st015-proof-create')->sole();
        $this->assertEquals(['code' => null, 'name' => null, 'location_note' => null, 'is_active' => null, 'version' => null], $createdAudit->before_data);
        $this->assertSame(3, Site::query()->findOrFail($id)->version);
        $this->assertDatabaseCount('request_results', 3);
        $this->assertDatabaseCount('audit_logs', 6);
    }

    public function test_directory_snapshot_and_recovery_recheck_current_global_and_opening_permissions_before_emitting(): void
    {
        $site = Site::factory()->create(['code' => 'ST015-FIRST']);
        $this->actingAs($this->actor, 'web');
        $added = false;
        DB::listen(function (QueryExecuted $event) use (&$added): void {
            if (! $added && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `sites`')) {
                $added = true;
                app(IdentityAdministration::class)->saveSite($this->actor, 'st015-during-snapshot', $this->body(['code' => 'ST015-SECOND']));
            }
        });
        $first = $this->data();
        $this->assertTrue($added);
        $this->assertSame(1, $first['records']['pagination']['total']);
        $this->assertSame(2, $this->data()['records']['pagination']['total']);
        $role = $this->actor->roles()->sole();
        $identity = Permission::query()->where('code', 'identity.manage')->value('id');
        $revoke = true;
        DB::listen(function (QueryExecuted $event) use ($role, $identity, &$revoke): void {
            if ($revoke && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `sites`')) {
                $revoke = false;
                $role->permissions()->detach($identity);
            }
        });
        $this->getJson('/crm/sites/data')->assertForbidden();
        $role->permissions()->attach($identity);
        $draft = $this->openingDraft($site, 'ST015-REVOKE-OPENING');
        $openingActor = $this->viewer(['identity.manage', 'opening-balances.manage'], [$site]);
        $openingRole = $openingActor->roles()->sole();
        $openingPermission = Permission::query()->where('code', 'opening-balances.manage')->value('id');
        $openingRevoked = false;
        DB::listen(function (QueryExecuted $event) use ($openingRole, $openingPermission, &$openingRevoked): void {
            if (! $openingRevoked && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `opening_balances`')) {
                $openingRevoked = true;
                $openingRole->permissions()->detach($openingPermission);
            }
        });
        $this->actingAs($openingActor, 'web')->getJson('/crm/sites/data')->assertForbidden();
        $this->assertTrue($openingRevoked);
        $this->assertDatabaseHas('opening_balances', ['id' => $draft['id']]);
        $this->actingAs($this->actor, 'web');
        $intent = $this->prepare(['code' => 'ST015-RECOVER-REVOKE']);
        $this->write($intent, 'st015-recover-revoke')->assertOk();
        $recoveryRevoked = false;
        DB::listen(function (QueryExecuted $event) use ($role, $identity, &$recoveryRevoked): void {
            if (! $recoveryRevoked && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `request_results`')) {
                $recoveryRevoked = true;
                $role->permissions()->detach($identity);
            }
        });
        $this->getJson($this->recoveryUrl('st015-recover-revoke', $intent['input_hash']))->assertForbidden();
        $this->assertTrue($recoveryRevoked);
    }

    /** @param list<string> $permissions @param list<Site> $sites */
    private function viewer(array $permissions, array $sites = []): User
    {
        $role = Role::factory()->create();
        foreach ($permissions as $code) {
            $permission = Permission::query()->firstOrCreate(['code' => $code], ['name' => $code, 'is_site_scoped' => $code !== 'identity.manage']);
            $role->permissions()->attach($permission);
        }
        $user = User::factory()->create();
        $user->roles()->attach($role);
        $user->sites()->attach(array_map(fn (Site $site) => $site->id, $sites));

        return $user;
    }

    /** @param array<string,mixed> $changes @return array<string,mixed> */
    private function body(array $changes = []): array
    {
        return [...['code' => 'ST015-NEW', 'name' => 'Sạp mới', 'location_note' => null, 'is_active' => true], ...$changes];
    }

    /** @param array<string,mixed> $changes @return array<string,mixed> */
    private function intentInput(array $changes = [], string $mode = 'create', ?string $id = null): array
    {
        return ['schema' => 1, 'mode' => $mode, 'target_id' => $id, 'body' => $this->body($changes)];
    }

    /** @param array<string,mixed> $changes @return array<string,mixed> */
    private function prepare(array $changes = [], string $mode = 'create', ?string $id = null): array
    {
        return $this->postJson('/crm/sites/save-intent', $this->intentInput($changes, $mode, $id))->assertOk()->json();
    }

    /** @param array<string,mixed> $intent */
    private function write(array $intent, string $key): TestResponse
    {
        $headers = ['Idempotency-Key' => $key];

        return $intent['mode'] === 'create'
            ? $this->postJson('/api/office/v1/sites', $intent['body'], $headers)
            : $this->putJson('/api/office/v1/sites/'.$intent['target_id'], $intent['body'], $headers);
    }

    /** @param array<string,mixed> $filters */
    private function dataUrl(array $filters = []): string
    {
        return '/crm/sites/data?'.http_build_query($filters);
    }

    /** @param array<string,mixed> $filters @return array<string,mixed> */
    private function data(array $filters = []): array
    {
        return $this->getJson($this->dataUrl($filters))->assertOk()->json();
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
        return '/crm/sites/save-result?'.http_build_query($this->recoveryQuery($key, $hash, $mode, $id, $version));
    }

    /** @return array{id:string,code:string} */
    private function openingDraft(Site $site, string $code): array
    {
        $actor = $this->viewer(['opening-balances.manage'], [$site]);
        $result = app(SaveOpeningBalance::class)->handle($actor, 'draft-'.$code, ['site_id' => $site->id, 'code' => $code,
            'opening_at' => '2026-12-06T23:00:00+07:00', 'count_confirmed' => true, 'counted_total_qty' => '0', 'notes' => 'Chưa ghi sổ, giữ nguyên bản nháp.', 'lines' => []]);

        return ['id' => $result['document_id'], 'code' => $code];
    }

    private function authFixture(User $user, string $session): AuthDevice
    {
        $expiry = app(Clock::class)->now()->modify('+30 days');
        $token = $user->createToken('ST015 auth fixture', ['*'], $expiry);
        $device = $user->authDevices()->create(['token_id' => $token->accessToken->id, 'name' => 'ST015 device', 'platform' => 'android', 'expires_at' => $expiry]);
        DB::table('sessions')->insert(['id' => $session, 'user_id' => $user->id, 'payload' => base64_encode(serialize([])), 'last_activity' => app(Clock::class)->now()->getTimestamp()]);

        return $device;
    }
}
