<?php

declare(strict_types=1);

namespace Tests\Feature\Core\Web;

use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\RequestResult;
use App\Models\Role;
use App\Models\Site;
use App\Models\Supplier;
use App\Models\User;
use App\Modules\Catalog\CatalogKind;
use App\Modules\Catalog\SaveCatalogEntry;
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

/** ST018 supplier metadata only. All fixtures use the unchanged native catalog writer. */
final class SupplierManagementPageTest extends TestCase
{
    use DatabaseMigrations, UsesCommittedTransferDatabase {
        UsesCommittedTransferDatabase::runDatabaseMigrations insteadof DatabaseMigrations;
    }

    private const OPERATION = 'catalog.suppliers.save';

    private User $actor;

    private int $sequence = 0;

    protected function beforeRefreshingDatabase(): void
    {
        app(TestDatabaseGuard::class)->assertSafe();
    }

    protected function setUp(): void
    {
        parent::setUp();
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-07T08:00:00.123456Z')));
        $this->travelTo(app(Clock::class)->now());
        Queue::fake();
        $this->withoutVite();
        $this->seed(PermissionSeeder::class);
        $this->actor = $this->viewer(['suppliers.manage']);
    }

    public function test_manager_without_assignments_and_assigned_readers_use_the_same_shared_catalog_without_extra_admin_grants(): void
    {
        $supplier = $this->supplier();
        $this->get('/crm/suppliers')->assertRedirect('/login');
        $this->getJson('/crm/suppliers/data')->assertUnauthorized();
        $this->actingAs($this->actor, 'web');
        $this->assertSame(0, $this->actor->sites()->count());
        $this->assertSame(['suppliers.manage'], $this->actor->roles()->sole()->permissions()->pluck('permissions.code')->all());
        $this->get('/crm/suppliers')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Crm/Suppliers')->where('user.id', $this->actor->id)->where('isCreate', false)
            ->where('canManageSuppliers', true)->where('initialFilters.supplier_id', null));
        $this->get('/crm/suppliers/create')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('isCreate', true));
        $this->get('/crm/suppliers/'.$supplier->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('initialFilters.supplier_id', $supplier->id));
        $data = $this->data();
        $this->assertTrue($data['capabilities']['manage']);
        $this->assertNull($data['selected']);
        $this->assertSame([$supplier->id], array_column($data['records']['rows'], 'id'));
        $before = [Supplier::query()->count(), RequestResult::query()->count(), AuditLog::query()->count()];
        $site = Site::factory()->create(['is_active' => true]);
        $reader = $this->viewer(['suppliers.view'], [$site]);
        $this->actingAs($reader, 'web');
        $this->get('/crm/suppliers')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('canManageSuppliers', false));
        $this->assertSame($supplier->id, $this->data(['supplier_id' => $supplier->id])['selected']['id']);
        $this->assertFalse($this->data()['capabilities']['manage']);
        $this->get('/crm/suppliers/create')->assertForbidden();
        $this->postJson('/crm/suppliers/save-intent', $this->intent())->assertForbidden();
        $this->postJson('/api/office/v1/suppliers', $this->body(['code' => 'NOT-ALLOWED']), ['Idempotency-Key' => 'st018-reader-write'])->assertForbidden();
        $site->forceFill(['is_active' => false])->save();
        $this->getJson($this->dataUrl(['supplier_id' => $supplier->id]))->assertOk()->assertJsonPath('selected.id', $supplier->id);
        $reader->sites()->detach();
        $this->getJson('/crm/suppliers/data')->assertForbidden();
        $this->actingAs($this->viewer(['identity.manage']), 'web')->get('/crm/suppliers')->assertForbidden();
        $this->actingAs($this->viewer(['catalog.manage']), 'web')->getJson('/crm/suppliers/data')->assertForbidden();
        $this->assertSame($before, [Supplier::query()->count(), RequestResult::query()->count(), AuditLog::query()->count()]);
    }

    public function test_literal_unicode_contact_phone_search_strict_filters_and_exact_selection_outside_the_current_page(): void
    {
        $this->actingAs($this->actor, 'web');
        $literal = $this->supplier(['code' => 'A-LITERAL', 'name' => 'NCC Cà rốt 100% Khu_A', 'contact' => 'Chị Tư liên hệ', 'phone' => '+84 (90) 123-456']);
        $inactive = $this->supplier(['code' => 'B-INACTIVE', 'is_active' => false]);
        foreach (range(1, 21) as $number) {
            $this->supplier(['code' => 'P-'.str_pad((string) $number, 2, '0', STR_PAD_LEFT), 'name' => 'Nhà cung cấp số '.$number]);
        }
        $late = $this->supplier(['code' => 'ZZ-LAST']);
        foreach (['%', '_', 'Cà rốt', 'Chị Tư', '123-456'] as $search) {
            $result = $this->data(['search' => $search]);
            $this->assertSame(1, $result['records']['pagination']['total']);
            $this->assertSame([$literal->id], array_column($result['records']['rows'], 'id'));
        }
        $first = $this->data(['supplier_id' => strtoupper($late->id)]);
        $this->assertSame(['page' => 1, 'last_page' => 2, 'total' => 24, 'per_page' => 20], $first['records']['pagination']);
        $this->assertCount(20, $first['records']['rows']);
        $this->assertNotContains($late->id, array_column($first['records']['rows'], 'id'));
        $this->assertSame($late->id, $first['selected']['id']);
        $this->assertSame(1, $first['filters']['page']);
        $this->assertSame(2, $this->data(['page' => 999])['filters']['page']);
        $this->assertCount(4, $this->data(['page' => 2])['records']['rows']);
        $active = $this->data(['active' => '1']);
        $this->assertSame(23, $active['records']['pagination']['total']);
        $this->assertSame([$inactive->id], array_column($this->data(['active' => '0'])['records']['rows'], 'id'));
        foreach ([['page' => 0], ['page' => '1.5'], ['page' => ['1']], ['page' => 1000001], ['active' => 'yes'],
            ['supplier_id' => 'bad'], ['search' => str_repeat('a', 201)], ['per_page' => 20], ['site_id' => (string) Str::uuid()]] as $bad) {
            $this->getJson($this->dataUrl($bad))->assertUnprocessable();
        }
        $this->getJson($this->dataUrl(['supplier_id' => (string) Str::uuid()]))->assertNotFound();
        $this->getJson($this->dataUrl(['search' => 'not-found']))->assertOk()->assertJsonCount(0, 'records.rows')->assertJsonPath('records.pagination.last_page', 1);
    }

    public function test_prepare_is_readonly_and_normalizes_all_seven_fields_without_replacing_native_unique_or_version_validation(): void
    {
        $this->actingAs($this->actor, 'web');
        $prepared = $this->prepare(['code' => '  ncc-01  ', 'name' => "  NCC / Đà\u{2028}Nẵng\u{2029}A  ",
            'phone' => '  +84 (90) 123-456  ', 'address' => '  ', 'contact' => '  Chị Tư  ', 'notes' => '', 'is_active' => false]);
        $expected = ['code' => 'NCC-01', 'name' => "NCC / Đà\u{2028}Nẵng\u{2029}A", 'phone' => '+84 (90) 123-456',
            'address' => null, 'contact' => 'Chị Tư', 'notes' => null, 'is_active' => false];
        $this->assertSame($expected, $prepared['body']);
        $this->assertCount(7, $prepared);
        $this->assertSame(self::OPERATION, $prepared['operation']);
        $this->assertSame($this->nativeHash(null, $expected), $prepared['input_hash']);
        $this->assertDatabaseCount('suppliers', 0);
        $this->assertDatabaseCount('request_results', 0);
        $this->assertDatabaseCount('audit_logs', 0);
        $bad = [
            $this->intent(['code' => str_repeat('A', 41)]), $this->intent(['name' => str_repeat('n', 201)]),
            $this->intent(['phone' => str_repeat('1', 33)]), $this->intent(['phone' => 'not-a-phone']),
            $this->intent(['address' => str_repeat('a', 501)]), $this->intent(['contact' => str_repeat('c', 201)]),
            $this->intent(['notes' => str_repeat('n', 5001)]), $this->intent(['site_id' => null]),
            $this->intent(['confirm_duplicate_phone' => false]), $this->intent(['is_active' => '1']), $this->intent(['version' => 1]),
            [...$this->intent(), 'schema' => '1'], [...$this->intent(), 'unknown' => true],
        ];
        $missing = $this->intent();
        unset($missing['body']['notes']);
        $bad[] = $missing;
        foreach ($bad as $value) {
            $this->postJson('/crm/suppliers/save-intent', $value)->assertUnprocessable();
        }
        $created = $this->write($prepared, 'st018-create-canonical')->assertOk()->json();
        $this->assertSame($prepared['input_hash'], $this->claim('st018-create-canonical')->payload_hash);
        $duplicate = $this->prepare(['code' => 'ncc-01']);
        $this->write($duplicate, 'st018-native-duplicate')->assertUnprocessable()->assertJsonValidationErrors('code', 'details.errors');
        $future = $this->prepare(['code' => 'ncc-01', 'version' => 4294967295], 'update', strtoupper($created['document_id']));
        $this->assertSame($created['document_id'], $future['target_id']);
        $this->write($future, 'st018-native-version')->assertConflict()->assertJsonPath('code', 'CATALOG_VERSION_CONFLICT')->assertJsonPath('details.current.version', 1);
        foreach (['1', true, 0, 4294967296] as $version) {
            $this->postJson('/crm/suppliers/save-intent', $this->intent(['version' => $version], 'update', $created['document_id']))->assertUnprocessable();
        }
        $this->assertDatabaseCount('request_results', 1);
        $this->assertDatabaseCount('audit_logs', 2);
    }

    public function test_native_cookie_create_update_replay_status_full_replacement_and_conflicts_preserve_only_catalog_state(): void
    {
        $this->actingAs($this->actor, 'web');
        $create = $this->prepare();
        $first = $this->write($create, 'st018-native-create')->assertOk()->json();
        $this->assertCount(8, $first);
        $this->assertSame(self::OPERATION, $first['operation']);
        $this->assertNull($first['site_id']);
        $this->assertSame('ACTIVE', $first['status']);
        $this->assertEntry($first['entry'], $create['body'], 1);
        $update = $this->prepare(['name' => 'NCC đã ngừng', 'is_active' => false, 'version' => 1], 'update', $first['document_id']);
        $second = $this->write($update, 'st018-native-update')->assertOk()->json();
        $this->assertSame('INACTIVE', $second['status']);
        $this->assertSame(2, $second['version']);
        $this->write($create, 'st018-native-create')->assertOk()->assertExactJson($first);
        $this->write($update, 'st018-native-update')->assertOk()->assertExactJson($second);
        $this->write($update, 'st018-native-stale')->assertConflict()->assertJsonPath('code', 'CATALOG_VERSION_CONFLICT')
            ->assertJsonPath('details.current.id', $first['document_id'])->assertJsonPath('details.current.version', 2);
        $this->write([...$update, 'body' => [...$update['body'], 'name' => 'Ý định khác']], 'st018-native-update')
            ->assertConflict()->assertJsonPath('code', 'REQUEST_KEY_CONFLICT');
        // The native writer still performs replacement when a caller omits optional fields.
        $third = $this->putJson('/api/office/v1/suppliers/'.$first['document_id'], ['code' => $first['entry']['code'],
            'name' => 'Native replacement', 'is_active' => true, 'version' => 2], ['Idempotency-Key' => 'st018-native-replacement'])->assertOk()->json();
        foreach (['phone', 'address', 'contact', 'notes'] as $field) {
            $this->assertNull($third['entry'][$field]);
        }
        $this->assertSame(3, $third['version']);
        $this->assertDatabaseCount('suppliers', 1);
        $this->assertDatabaseCount('request_results', 3);
        $this->assertDatabaseCount('audit_logs', 6);
        foreach (['stock_events', 'stock_movements', 'stock_balances', 'cash_events', 'sales', 'receivable_entries', 'purchase_plans', 'user_site_assignment_histories'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->getJson('/api/office/v1/request-results?'.http_build_query(['operation' => self::OPERATION, 'request_key' => 'st018-native-create']))->assertUnprocessable();
    }

    public function test_original_pii_entry_and_native_hash_recover_both_original_acks_after_later_edits(): void
    {
        $this->actingAs($this->actor, 'web');
        $create = $this->prepare(['phone' => '+84 901-111-111', 'address' => 'Địa chỉ A', 'contact' => 'Người A', 'notes' => 'Ghi chú A']);
        $first = $this->write($create, 'st018-original-create')->assertOk()->json();
        $id = $first['document_id'];
        $edit = $this->prepare(['name' => 'NCC B', 'phone' => '+84 902-222-222', 'address' => 'Địa chỉ B', 'contact' => 'Người B',
            'notes' => 'Ghi chú B', 'is_active' => false, 'version' => 1], 'update', $id);
        $second = $this->write($edit, 'st018-original-edit')->assertOk()->json();
        $this->write($this->prepare(['name' => 'NCC C hiện tại', 'phone' => '+84 903-333-333', 'version' => 2], 'update', $id), 'st018-later')->assertOk();
        $this->recover($create, 'st018-original-create')->assertOk()->assertExactJson($first);
        $this->recover($edit, 'st018-original-edit')->assertOk()->assertExactJson($second);
        $this->assertSame('NCC C hiện tại', $this->data(['supplier_id' => $id])['selected']['name']);
        $saved = AuditLog::query()->where('action', 'catalog.suppliers.saved')->where('request_key', 'st018-original-edit')->sole();
        $this->assertSame('[REDACTED]', $saved->after_data['phone']);
        $this->assertSame('[REDACTED]', $saved->after_data['address']);
        $this->assertSame('Người B', $saved->after_data['contact']);
        $claim = $this->claim('st018-original-edit');
        $original = $claim->result_payload;
        $this->assertSame('+84 902-222-222', $original['entry']['phone']);
        // Still a syntactically valid phone and redacted audit. Only the original input binding proves it.
        $claim->forceFill(['result_payload' => [...$original, 'entry' => [...$original['entry'], 'phone' => '+84 909-999-999']]])->save();
        $this->recover($edit, 'st018-original-edit')->assertNotFound();
        $claim->forceFill(['result_payload' => $original])->save();
        foreach ([[...$original, 'status' => 'ACTIVE'], [...$original, 'version' => '2'], [...$original, 'posted_at' => '2026-02-30T08:00:00.123456Z'],
            [...$original, 'posted_at' => '2000-01-01T08:00:00.123456Z'],
            [...$original, 'posted_at' => '2026-12-07T08:00:00Z'], [...$original, 'entry' => [...$original['entry'], 'version' => 3]]] as $invalid) {
            $claim->forceFill(['result_payload' => $invalid])->save();
            $this->recover($edit, 'st018-original-edit')->assertNotFound();
        }
        $claim->forceFill(['result_payload' => $original])->save();
        $this->recover($edit, 'st018-original-edit')->assertOk()->assertExactJson($second);
        $this->assertSame(3, Supplier::query()->findOrFail($id)->version);

        // A frozen clock alone cannot detect an incorrect equality requirement.
        // Use deterministic distinct native instants, not wall-clock timing.
        $previousClock = app(Clock::class);
        app()->instance(Clock::class, new class implements Clock
        {
            private DateTimeImmutable $instant;

            public function __construct()
            {
                $this->instant = new DateTimeImmutable('2026-12-07T08:00:01.000000Z');
            }

            public function now(): DateTimeImmutable
            {
                $current = $this->instant;
                $this->instant = $this->instant->modify('+1 microsecond');

                return $current;
            }
        });
        // HTTP route controllers retain injected services between test requests.
        foreach (app('router')->getRoutes() as $route) {
            $route->flushController();
        }
        try {
            $unequal = $this->prepare(['code' => 'UNEQUAL-CLOCK']);
            $unequalAck = $this->write($unequal, 'st018-unequal-clock')->assertOk()->json();
            $savedAt = AuditLog::query()->where('request_key', 'st018-unequal-clock')->where('action', 'catalog.suppliers.saved')->sole()->recorded_at;
            $postedAt = new DateTimeImmutable($unequalAck['posted_at']);
            $claimedAt = $this->claim('st018-unequal-clock')->posted_at;
            $completedAt = AuditLog::query()->where('request_key', 'st018-unequal-clock')->where('action', 'command.completed')->sole()->recorded_at;
            $this->assertTrue($savedAt < $postedAt && $postedAt < $claimedAt && $claimedAt < $completedAt,
                'The positive proof must exercise four strictly ordered, unequal microsecond instants.');
            $this->recover($unequal, 'st018-unequal-clock')->assertOk()->assertExactJson($unequalAck);
        } finally {
            app()->instance(Clock::class, $previousClock);
            foreach (app('router')->getRoutes() as $route) {
                $route->flushController();
            }
        }
    }

    public function test_recovery_requires_owned_global_claim_exact_two_safe_audits_and_keeps_pending_missing_conflict_distinct_without_pii(): void
    {
        $this->actingAs($this->actor, 'web');
        $create = $this->prepare();
        $this->recover($create, 'st018-pending')->assertNotFound()->assertJsonPath('code', 'REQUEST_RESULT_NOT_FOUND')->assertJsonMissingPath('entry');
        $pending = RequestResult::query()->create(['operation' => self::OPERATION, 'request_key' => 'st018-pending',
            'actor_user_id' => $this->actor->id, 'site_id' => null, 'payload_hash' => $create['input_hash']]);
        $this->recover($create, 'st018-pending')->assertStatus(202)->assertExactJson(['operation' => self::OPERATION,
            'request_key' => 'st018-pending', 'site_id' => null, 'status' => 'PROCESSING']);
        $pending->forceFill(['payload_hash' => str_repeat('b', 64)])->save();
        $this->recover($create, 'st018-pending')->assertConflict()->assertJsonPath('code', 'REQUEST_KEY_CONFLICT')->assertJsonMissingPath('entry');
        $pending->forceFill(['payload_hash' => $create['input_hash'], 'result_reference' => (string) Str::uuid()])->save();
        $this->recover($create, 'st018-pending')->assertNotFound();
        $ack = $this->write($create, 'st018-audited-create')->assertOk()->json();
        $edit = $this->prepare(['name' => 'NCC audit update', 'version' => 1], 'update', $ack['document_id']);
        $second = $this->write($edit, 'st018-audited-update')->assertOk()->json();
        $saved = AuditLog::query()->where('action', 'catalog.suppliers.saved')->where('request_key', 'st018-audited-update')->sole();
        $before = $saved->before_data;
        $after = $saved->after_data;
        $saved->forceFill(['before_data' => [...$before, 'version' => '1']])->save();
        $this->recover($edit, 'st018-audited-update')->assertNotFound();
        $saved->forceFill(['before_data' => $before, 'after_data' => [...$after, 'name' => 'Sai liên kết audit']])->save();
        $this->recover($edit, 'st018-audited-update')->assertNotFound();
        $saved->forceFill(['after_data' => $after])->save();
        $done = AuditLog::query()->where('action', 'command.completed')->where('request_key', 'st018-audited-update')->sole();
        $extra = $done->replicate();
        $extra->id = (string) Str::uuid();
        $extra->save();
        $this->recover($edit, 'st018-audited-update')->assertNotFound();
        $extra->delete();
        $this->recover($edit, 'st018-audited-update')->assertOk()->assertExactJson($second);
        $claim = $this->claim('st018-audited-update');
        $site = Site::factory()->create();
        $claim->forceFill(['site_id' => $site->id])->save();
        $this->recover($edit, 'st018-audited-update')->assertNotFound();
        $claim->forceFill(['site_id' => null])->save();
        $this->actingAs($this->viewer(['suppliers.manage']), 'web');
        $this->recover($edit, 'st018-audited-update')->assertNotFound()->assertJsonMissingPath('entry');
        $this->actingAs($this->actor, 'web');
        foreach (['site_id', 'operation', 'unknown'] as $key) {
            $this->getJson($this->recoveryUrl($create, 'st018-audited-create', [$key => 'unsupported']))->assertUnprocessable();
        }
        $this->getJson($this->recoveryUrl($create, 'st018-audited-create', ['target_id' => $ack['document_id']]))->assertUnprocessable();
        $this->recover($edit, 'st018-audited-update')->assertOk()->assertExactJson($second);
    }

    public function test_result_read_survives_manage_revocation_only_with_current_native_assigned_read_permission(): void
    {
        $site = Site::factory()->create(['is_active' => false]);
        $this->actor->sites()->attach($site);
        $this->actingAs($this->actor, 'web');
        $create = $this->prepare();
        $ack = $this->write($create, 'st018-readable-original')->assertOk()->json();
        $role = $this->actor->roles()->sole();
        $role->permissions()->sync(Permission::query()->where('code', 'suppliers.view')->pluck('id'));
        $this->assertFalse($this->data()['capabilities']['manage']);
        $this->recover($create, 'st018-readable-original')->assertOk()->assertExactJson($ack);
        $this->write($create, 'st018-readable-original')->assertOk()->assertExactJson($ack);
        $this->write($create, 'st018-new-disallowed')->assertForbidden();
        $this->postJson('/crm/suppliers/save-intent', $this->intent())->assertForbidden();
        $this->actor->sites()->detach();
        $this->recover($create, 'st018-readable-original')->assertForbidden()->assertJsonMissingPath('entry');
        $this->actor->sites()->attach($site);
        $this->actor->forceFill(['is_active' => false])->save();
        $this->recover($create, 'st018-readable-original')->assertForbidden();
        $this->assertDatabaseCount('suppliers', 1);
        $this->assertDatabaseCount('request_results', 1);
    }

    public function test_snapshot_and_final_fresh_authorization_cover_supplier_metadata_and_every_result_state(): void
    {
        $supplier = $this->supplier(['name' => 'NCC trước snapshot', 'phone' => '0901000001']);
        $this->actingAs($this->actor, 'web');
        $changed = false;
        DB::listen(function (QueryExecuted $event) use ($supplier, &$changed): void {
            if (! $changed && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `suppliers`')) {
                $changed = true;
                $this->nativeEdit($supplier, ['name' => 'NCC sau snapshot', 'phone' => '0902000002'], 'st018-during-snapshot');
            }
        });
        $first = $this->data(['supplier_id' => $supplier->id]);
        $this->assertTrue($changed);
        $this->assertSame('NCC trước snapshot', $first['selected']['name']);
        $this->assertSame(1, $first['selected']['version']);
        $this->assertSame('0901000001', $first['records']['rows'][0]['phone']);
        $second = $this->data(['supplier_id' => $supplier->id]);
        $this->assertSame('NCC sau snapshot', $second['selected']['name']);
        $this->assertSame(2, $second['selected']['version']);
        $role = $this->actor->roles()->sole();
        $manage = Permission::query()->where('code', 'suppliers.manage')->sole()->id;
        $revoke = true;
        DB::listen(function (QueryExecuted $event) use ($role, $manage, &$revoke): void {
            if ($revoke && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `suppliers`')) {
                $revoke = false;
                $role->permissions()->detach($manage);
            }
        });
        $response = $this->getJson($this->dataUrl(['supplier_id' => $supplier->id]))->assertForbidden();
        $this->assertStringNotContainsString('0902000002', $response->getContent());
        $role->permissions()->attach($manage);
        $prepared = $this->prepare(['code' => 'CURRENT-RESULT']);
        $this->write($prepared, 'st018-current-result')->assertOk();
        $recoveryRevoked = false;
        DB::listen(function (QueryExecuted $event) use ($role, $manage, &$recoveryRevoked): void {
            if (! $recoveryRevoked && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `request_results`')) {
                $recoveryRevoked = true;
                $role->permissions()->detach($manage);
            }
        });
        $this->recover($prepared, 'st018-current-result')->assertForbidden()->assertJsonMissingPath('entry');
        $this->assertTrue($recoveryRevoked);
        $role->permissions()->attach($manage);
        RequestResult::query()->create(['operation' => self::OPERATION, 'request_key' => 'st018-current-pending',
            'actor_user_id' => $this->actor->id, 'site_id' => null, 'payload_hash' => $prepared['input_hash']]);
        $pendingRevoked = false;
        DB::listen(function (QueryExecuted $event) use ($role, $manage, &$pendingRevoked): void {
            if (! $pendingRevoked && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `request_results`')) {
                $pendingRevoked = true;
                $role->permissions()->detach($manage);
            }
        });
        $this->recover($prepared, 'st018-current-pending')->assertForbidden()->assertJsonMissingPath('entry');
        $this->assertTrue($pendingRevoked);
    }

    /** @param list<string> $permissions @param list<Site> $sites */
    private function viewer(array $permissions, array $sites = []): User
    {
        $role = Role::factory()->create();
        $ids = Permission::query()->whereIn('code', $permissions)->pluck('id');
        $this->assertCount(count($permissions), $ids);
        $role->permissions()->sync($ids);
        $user = User::factory()->create();
        $user->roles()->attach($role);
        foreach ($sites as $site) {
            $user->sites()->attach($site);
        }

        return $user;
    }

    /** @param array<string,mixed> $changes @return array<string,mixed> */
    private function body(array $changes = []): array
    {
        return [...['code' => 'NCC-ST018', 'name' => 'Nhà cung cấp ST018', 'phone' => '0901234567', 'address' => 'Địa chỉ NCC',
            'contact' => 'Người liên hệ NCC', 'notes' => 'Ghi chú NCC', 'is_active' => true], ...$changes];
    }

    /** @param array<string,mixed> $changes @return array<string,mixed> */
    private function intent(array $changes = [], string $mode = 'create', ?string $id = null): array
    {
        return ['schema' => 1, 'mode' => $mode, 'target_id' => $id, 'body' => $this->body($changes)];
    }

    /** @param array<string,mixed> $changes @return array<string,mixed> */
    private function prepare(array $changes = [], string $mode = 'create', ?string $id = null): array
    {
        return $this->postJson('/crm/suppliers/save-intent', $this->intent($changes, $mode, $id))->assertOk()->json();
    }

    /** @param array<string,mixed> $prepared */
    private function write(array $prepared, string $key): TestResponse
    {
        return $prepared['mode'] === 'create'
            ? $this->postJson('/api/office/v1/suppliers', $prepared['body'], ['Idempotency-Key' => $key])
            : $this->putJson('/api/office/v1/suppliers/'.$prepared['target_id'], $prepared['body'], ['Idempotency-Key' => $key]);
    }

    /** @param array<string,mixed> $prepared @param array<string,mixed> $extra */
    private function recoveryUrl(array $prepared, string $key, array $extra = []): string
    {
        $query = ['request_key' => $key, 'mode' => $prepared['mode'], 'expected_input_hash' => $prepared['input_hash'],
            ...($prepared['mode'] === 'update' ? ['target_id' => $prepared['target_id'], 'expected_version' => $prepared['body']['version']] : []), ...$extra];

        return '/crm/suppliers/save-result?'.http_build_query($query);
    }

    /** @param array<string,mixed> $prepared */
    private function recover(array $prepared, string $key): TestResponse
    {
        return $this->getJson($this->recoveryUrl($prepared, $key));
    }

    /** @param array<string,mixed> $filters */
    private function dataUrl(array $filters = []): string
    {
        return '/crm/suppliers/data?'.http_build_query($filters);
    }

    /** @param array<string,mixed> $filters @return array<string,mixed> */
    private function data(array $filters = []): array
    {
        return $this->getJson($this->dataUrl($filters))->assertOk()->json();
    }

    /** @param array<string,mixed> $changes */
    private function supplier(array $changes = []): Supplier
    {
        $number = ++$this->sequence;
        $saved = app(SaveCatalogEntry::class)->handle($this->actor, CatalogKind::Suppliers,
            $this->body(['code' => 'FIX-'.str_pad((string) $number, 3, '0', STR_PAD_LEFT), ...$changes]), 'st018-fixture-'.$number);

        return Supplier::query()->findOrFail($saved['document_id']);
    }

    /** @param array<string,mixed> $changes */
    private function nativeEdit(Supplier $supplier, array $changes, string $key): void
    {
        $current = $supplier->fresh();
        $body = $current->only(['code', 'name', 'phone', 'address', 'contact', 'notes', 'is_active', 'version']);
        app(SaveCatalogEntry::class)->handle($this->actor, CatalogKind::Suppliers, [...$body, ...$changes], $key, $supplier->id);
    }

    private function claim(string $key): RequestResult
    {
        return RequestResult::query()->where('operation', self::OPERATION)->where('request_key', $key)->sole();
    }

    /** @param array<string,mixed> $body */
    private function nativeHash(?string $id, array $body): string
    {
        $fields = array_diff_key($body, ['version' => true]);

        return app(CanonicalPayload::class)->hash(['site_id' => null, 'payload' => ['id' => $id, 'fields' => $fields,
            'version' => $body['version'] ?? null, 'confirm_duplicate_phone' => false]]);
    }

    /** @param array<string,mixed> $entry @param array<string,mixed> $body */
    private function assertEntry(array $entry, array $body, int $version): void
    {
        $this->assertCount(11, $entry);
        foreach (array_diff_key($body, ['version' => true]) as $field => $value) {
            $this->assertSame($value, $entry[$field]);
        }
        $this->assertSame($version, $entry['version']);
        $this->assertTrue(Str::isUuid($entry['id']));
        foreach (['created_at', 'updated_at'] as $field) {
            $this->assertMatchesRegularExpression('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{6}Z\z/D', $entry[$field]);
        }
        foreach (['debt', 'payments', 'payable', 'stock_qty', 'password'] as $field) {
            $this->assertArrayNotHasKey($field, $entry);
        }
    }
}
