<?php

declare(strict_types=1);

namespace Tests\Feature\Core\Web;

use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Reason;
use App\Models\RequestResult;
use App\Models\Site;
use App\Models\User;
use App\Modules\Catalog\CatalogKind;
use App\Modules\Catalog\SaveCatalogEntry;
use App\Support\Clock\Clock;
use App\Support\Commands\CanonicalPayload;
use DateTimeImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Core\Catalog\CatalogTestCase;
use Tests\Unit\Shared\FrozenClock;

/** ST021 Reason metadata; all original command/audit fixtures use the native writer. */
final class ReasonCatalogPageTest extends CatalogTestCase
{
    private const OPERATION = 'catalog.reasons.save';

    private User $manager;

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-07T08:00:00.123456Z')));
        $this->travelTo(app(Clock::class)->now());
        Queue::fake();
        $this->withoutVite();
        $this->manager = $this->actorWith(['catalog.manage']);
    }

    public function test_shared_reason_directory_admits_global_manager_or_assigned_historical_reader_without_other_module_grants(): void
    {
        $reason = $this->reason();
        $this->get('/crm/reasons')->assertRedirect('/login');
        $this->getJson('/crm/reasons/data')->assertUnauthorized();
        $this->actingAs($this->manager, 'web');
        $this->assertSame(0, $this->manager->sites()->count());
        $this->assertSame(['catalog.manage'], $this->manager->roles()->sole()->permissions()->pluck('permissions.code')->all());
        $this->get('/crm/reasons')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->component('Crm/ReasonCatalog')->where('user.id', $this->manager->id)->where('isCreate', false)
            ->where('initialFilters.reason_id', null)->where('canManageReasons', true));
        $this->get('/crm/reasons/create')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('isCreate', true));
        $this->assertNull($this->data()['selected_reason']);
        $this->get('/crm/reasons/'.strtoupper($reason->id))->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->where('initialFilters.reason_id', $reason->id));
        $site = Site::factory()->create(['is_active' => false]);
        $reader = $this->actorWith(['catalog.view'], [$site]);
        $this->actingAs($reader, 'web');
        $data = $this->data(['reason_id' => $reason->id]);
        $this->assertFalse($data['capabilities']['manage']);
        $this->assertSame([$site->id], $data['scope']['catalog_site_ids']);
        $this->assertSame($reason->id, $data['selected_reason']['id']);
        $this->get('/crm/reasons/'.$reason->id)->assertOk();
        $this->get('/crm/reasons/create')->assertForbidden();
        $this->postJson('/crm/reasons/save-intent', $this->intent())->assertForbidden();
        $reader->sites()->detach();
        $this->getJson('/crm/reasons/data')->assertForbidden();
        foreach (['identity.manage', 'inventory.adjust', 'wastage.create', 'stock.view', 'costs.manage'] as $permission) {
            $this->actingAs($this->actorWith([$permission], [$site]), 'web')->getJson('/crm/reasons/data')->assertForbidden();
        }
    }

    public function test_exact_two_row_paging_and_independent_selection_reject_invented_filters_and_invalid_record_routes(): void
    {
        $this->reason(['code' => 'A01', 'name' => 'Dập nát', 'type' => 'WASTE']);
        $this->reason(['code' => 'A02', 'name' => 'Cân sai', 'type' => 'ADJUSTMENT', 'is_active' => false]);
        $third = $this->reason(['code' => 'A03', 'name' => 'Hao hụt khác', 'type' => 'WASTE']);
        $this->reason(['code' => 'A04', 'type' => 'ADJUSTMENT']);
        $this->actingAs($this->manager, 'web');
        $before = $this->protectedCounts();
        $data = $this->data(['reason_id' => strtoupper($third->id)]);
        $this->assertSame(['page' => 1, 'last_page' => 2, 'total' => 4, 'per_page' => 2], $data['pagination']);
        $this->assertSame(['A01', 'A02'], array_column($data['reasons'], 'code'));
        $this->assertSame($third->id, $data['selected_reason']['id']);
        $this->assertSame(1, $data['filters']['page']);
        $this->assertSame(2, $this->data(['page' => 999])['filters']['page']);
        $this->assertNull($this->data(['page' => 2])['selected_reason']);
        foreach ($data['reasons'] as $row) {
            $this->assertCount(8, $row);
            foreach (['unit', 'category', 'image_url', 'notes', 'description', 'stock_qty', 'price', 'site_id'] as $hidden) {
                $this->assertArrayNotHasKey($hidden, $row);
            }
        }
        foreach ([['search' => 'Dập'], ['type' => 'WASTE'], ['active' => 'all'], ['site_id' => (string) Str::uuid()],
            ['per_page' => 2], ['page' => 0], ['page' => '1.5'], ['page' => ['1']], ['page' => 1000001], ['reason_id' => 'bad']] as $bad) {
            $this->getJson($this->dataUrl($bad))->assertUnprocessable();
        }
        $this->get('/crm/reasons/not-a-reason')->assertNotFound();
        $this->get('/crm/reasons/'.Str::uuid())->assertNotFound();
        $this->getJson($this->dataUrl(['reason_id' => (string) Str::uuid()]))->assertNotFound();
        $this->assertSame($before, $this->protectedCounts());
        // Metadata corruption fixture: the DB's case-insensitive CHECK can admit
        // this value, but the global projection must not hide an off-page type.
        Reason::query()->whereKey($third->id)->update(['type' => 'waste']);
        $this->getJson('/crm/reasons/data')->assertConflict()->assertJsonPath('code', 'REASON_CATALOG_SOURCE_INCONSISTENT');
        Reason::query()->whereKey($third->id)->update(['type' => 'WASTE']);
        $this->getJson('/crm/reasons/data')->assertOk();
    }

    public function test_global_source_limit_is_checked_before_paging_without_truncating_or_writing_metadata(): void
    {
        // Query-only limit fixture, not fabricated native command/audit proof.
        for ($offset = 0; $offset < 20001; $offset += 1000) {
            $rows = [];
            foreach (range($offset, min(20000, $offset + 999)) as $n) {
                $rows[] = ['id' => (string) Str::uuid(), 'code' => 'BOUND-'.str_pad((string) $n, 6, '0', STR_PAD_LEFT),
                    'name' => 'Nguồn metadata giới hạn', 'type' => $n % 2 === 0 ? 'WASTE' : 'ADJUSTMENT', 'is_active' => true, 'version' => 1];
            }
            Reason::query()->insert($rows);
        }
        $this->actingAs($this->manager, 'web');
        $before = $this->protectedCounts();
        $this->getJson('/crm/reasons/data?page=999')->assertUnprocessable()->assertJsonPath('code', 'REASON_CATALOG_SOURCE_LIMIT');
        $this->assertSame($before, $this->protectedCounts());
    }

    public function test_readonly_prepare_freezes_four_native_fields_without_customer_product_or_site_data(): void
    {
        $this->actingAs($this->manager, 'web');
        $before = $this->protectedCounts();
        $prepared = $this->prepare(['code' => '  ld-21 ', 'name' => '  Lý do '."\u{2028}".' / cân '."\u{2029}".'  ']);
        $this->assertSame('LD-21', $prepared['body']['code']);
        $this->assertSame('Lý do '."\u{2028}".' / cân', $prepared['body']['name']);
        $this->assertCount(4, $prepared['body']);
        $this->assertSame($this->nativeHash(null, $prepared['body']), $prepared['input_hash']);
        $this->assertSame('catalog.reasons.save', $prepared['operation']);
        $this->prepare(['code' => str_repeat('A', 40), 'name' => str_repeat('ế', 200), 'type' => 'ADJUSTMENT', 'is_active' => false]);
        foreach ([['code' => '-BAD'], ['code' => str_repeat('A', 41)], ['name' => ' '], ['name' => str_repeat('ế', 201)],
            ['type' => 'waste'], ['type' => 'RETURN'], ['type' => null], ['is_active' => 1], ['is_active' => 'false'],
            ['unit' => 'kg'], ['category' => 'Khác'], ['image_attachment_id' => null], ['notes' => 'Không có trường này'],
            ['confirm_duplicate_phone' => false], ['site_id' => (string) Str::uuid()]] as $bad) {
            $this->postJson('/crm/reasons/save-intent', $this->intent($bad))->assertUnprocessable();
        }
        $missing = $this->intent();
        unset($missing['body']['type']);
        $this->postJson('/crm/reasons/save-intent', $missing)->assertUnprocessable();
        $this->postJson('/crm/reasons/save-intent?site_id='.Str::uuid(), $this->intent())->assertUnprocessable();
        foreach ([0, '1', 4294967296] as $version) {
            $this->postJson('/crm/reasons/save-intent', $this->intent(['version' => $version], 'update', (string) Str::uuid()))->assertUnprocessable();
        }
        $id = (string) Str::uuid();
        $update = $this->prepare(['version' => 4294967295], 'update', strtoupper($id));
        $this->assertSame($id, $update['target_id']);
        $this->assertCount(5, $update['body']);
        $this->assertSame($before, $this->protectedCounts());
    }

    public function test_native_office_type_change_archive_replay_and_rejections_preserve_original_history_without_stock_or_finance_writes(): void
    {
        $this->actingAs($this->manager, 'web');
        $before = $this->protectedCounts();
        $create = $this->prepare();
        $original = $this->write($create, 'reason-create')->assertOk()->json();
        $this->assertCount(8, $original);
        $this->assertCount(8, $original['entry']);
        $this->assertNull($original['site_id']);
        $this->assertSame(1, $original['version']);
        $this->assertSame($create['input_hash'], $this->claim('reason-create')->payload_hash);
        $savedOriginal = AuditLog::query()->where('request_key', 'reason-create')->where('action', 'catalog.reasons.saved')->sole()->after_data;
        $update = $this->prepare(['type' => 'ADJUSTMENT', 'name' => 'Đã đổi loại', 'version' => 1], 'update', $original['document_id']);
        $this->write($update, 'reason-type-change')->assertOk()->assertJsonPath('entry.type', 'ADJUSTMENT')->assertJsonPath('version', 2);
        $archive = $this->prepare(['type' => 'ADJUSTMENT', 'is_active' => false, 'version' => 2], 'update', $original['document_id']);
        $this->write($archive, 'reason-archive')->assertOk()->assertJsonPath('status', 'INACTIVE')->assertJsonPath('version', 3);
        $this->write($create, 'reason-create')->assertOk()->assertExactJson($original);
        $this->write($update, 'reason-stale')->assertConflict()->assertJsonPath('code', 'CATALOG_VERSION_CONFLICT')
            ->assertJsonPath('details.current.version', 3);
        $this->write($this->prepare(['name' => 'Khác nội dung']), 'reason-create')->assertConflict()->assertJsonPath('code', 'REQUEST_KEY_CONFLICT');
        $this->write($this->prepare(['code' => strtolower($original['entry']['code'])]), 'reason-duplicate')->assertUnprocessable();
        $this->assertSame($savedOriginal, AuditLog::query()->where('request_key', 'reason-create')->where('action', 'catalog.reasons.saved')->sole()->after_data);
        $this->assertSame('WASTE', $savedOriginal['type']);
        $after = $this->protectedCounts();
        foreach (array_diff_key($before, ['reasons' => true, 'request_results' => true, 'audit_logs' => true]) as $table => $count) {
            $this->assertSame($count, $after[$table], $table);
        }
        $this->assertSame($before['reasons'] + 1, $after['reasons']);
        $this->assertSame($before['request_results'] + 3, $after['request_results']);
        $this->assertSame($before['audit_logs'] + 6, $after['audit_logs']);
    }

    public function test_original_entry_and_ack_survive_later_type_edits_and_write_loss_with_inclusive_unequal_native_clocks(): void
    {
        app()->instance(Clock::class, new class implements Clock
        {
            private DateTimeImmutable $instant;

            public function __construct()
            {
                $this->instant = new DateTimeImmutable('2026-12-07T08:00:00.123456Z');
            }

            public function now(): DateTimeImmutable
            {
                $current = $this->instant;
                $this->instant = $current->modify('+1 microsecond');

                return $current;
            }
        });
        $this->actingAs($this->manager, 'web');
        $create = $this->prepare();
        $original = $this->write($create, 'original-create')->assertOk()->json();
        $update = $this->prepare(['type' => 'ADJUSTMENT', 'name' => 'Điều chỉnh gốc', 'version' => 1], 'update', $original['document_id']);
        $second = $this->write($update, 'original-update')->assertOk()->json();
        $later = $this->prepare(['type' => 'WASTE', 'name' => 'Thông tin hiện tại', 'is_active' => false, 'version' => 2], 'update', $original['document_id']);
        $this->write($later, 'later-update')->assertOk()->assertJsonPath('version', 3);
        $claim = $this->claim('original-create');
        $saved = AuditLog::query()->where('request_key', 'original-create')->where('action', 'catalog.reasons.saved')->sole();
        $done = AuditLog::query()->where('request_key', 'original-create')->where('action', 'command.completed')->sole();
        $this->assertTrue($saved->recorded_at < new DateTimeImmutable($original['posted_at']));
        $this->assertTrue(new DateTimeImmutable($original['posted_at']) < $claim->posted_at);
        $this->assertTrue($claim->posted_at < $done->recorded_at);
        $before = $this->protectedCounts();
        $this->recover($create, 'original-create')->assertOk()->assertExactJson($original);
        $this->recover($update, 'original-update')->assertOk()->assertExactJson($second);
        $site = Site::factory()->create(['is_active' => false]);
        $this->manager->sites()->attach($site);
        $view = Permission::query()->firstOrCreate(['code' => 'catalog.view'], ['name' => 'Xem danh mục', 'is_site_scoped' => true]);
        $this->manager->roles()->sole()->permissions()->sync([$view->id]);
        $this->recover($create, 'original-create')->assertOk()->assertExactJson($original);
        $this->write($create, 'original-create')->assertOk()->assertExactJson($original);
        $this->postJson('/crm/reasons/save-intent', $this->intent())->assertForbidden();
        $this->write($create, 'new-after-write-loss')->assertForbidden();
        $this->getJson('/api/office/v1/request-results?'.http_build_query(['operation' => self::OPERATION,
            'request_key' => 'original-create', 'site_id' => $site->id]))->assertUnprocessable();
        $this->assertSame($before, $this->protectedCounts());
        $this->manager->sites()->detach();
        $this->recover($create, 'original-create')->assertForbidden();
    }

    public function test_missing_pending_hash_and_owned_unproven_claims_remain_distinct_and_never_write_or_replace_original_values(): void
    {
        $this->actingAs($this->manager, 'web');
        $prepared = $this->prepare();
        $this->recover($prepared, 'missing')->assertNotFound()->assertJsonPath('code', 'REQUEST_RESULT_NOT_FOUND');
        $pending = RequestResult::query()->create(['operation' => self::OPERATION, 'request_key' => 'pending',
            'actor_user_id' => $this->manager->id, 'site_id' => null, 'payload_hash' => $prepared['input_hash']]);
        $this->recover($prepared, 'pending')->assertStatus(202)->assertExactJson(['operation' => self::OPERATION,
            'request_key' => 'pending', 'site_id' => null, 'status' => 'PROCESSING']);
        $this->getJson($this->recoveryUrl($prepared, 'pending', ['expected_input_hash' => str_repeat('0', 64)]))
            ->assertConflict()->assertJsonPath('code', 'REQUEST_KEY_CONFLICT');
        foreach ([['site_id' => (string) Str::uuid()], ['confirm_duplicate_phone' => '0'], ['target_id' => (string) Str::uuid()],
            ['expected_version' => '1'], ['expected_input_hash' => 'bad']] as $bad) {
            $this->getJson($this->recoveryUrl($prepared, 'pending', $bad))->assertUnprocessable();
        }
        $this->actingAs($this->actorWith(['catalog.manage']), 'web');
        $this->recover($prepared, 'pending')->assertNotFound();
        $this->actingAs($this->manager, 'web');
        $pending->forceFill(['result_reference' => (string) Str::uuid()])->save();
        $this->assertUnproven($prepared, 'pending');
        $pending->forceFill(['posted_at' => app(Clock::class)->now(), 'result_payload' => []])->save();
        $this->assertUnproven($prepared, 'pending');
        $original = $this->write($prepared, 'typed-original')->assertOk()->json();
        $claim = $this->claim('typed-original');
        $raw = $claim->result_payload;
        $before = $this->protectedCounts();
        foreach ([['status' => false], ['version' => '1'], ['posted_at' => '2026-02-30T08:00:00.123456Z'],
            ['posted_at' => '2020-01-01T00:00:00.000000Z'], ['extra' => true], ['entry' => [...$raw['entry'], 'unit' => 'kg']],
            ['entry' => [...$raw['entry'], 'type' => 'UNKNOWN']], ['entry' => [...$raw['entry'], 'name' => 'Giá trị giả']]] as $tamper) {
            $claim->forceFill(['result_payload' => [...$raw, ...$tamper]])->save();
            $this->assertUnproven($prepared, 'typed-original');
        }
        $claim->forceFill(['result_payload' => $raw])->save();
        $saved = AuditLog::query()->where('request_key', 'typed-original')->where('action', 'catalog.reasons.saved')->sole();
        $after = $saved->after_data;
        $forgedEntry = [...$raw['entry'], 'name' => 'Giả đồng bộ cả kết quả và audit'];
        $claim->forceFill(['result_payload' => [...$raw, 'entry' => $forgedEntry]])->save();
        $saved->forceFill(['after_data' => $forgedEntry])->save();
        $this->assertUnproven($prepared, 'typed-original');
        $claim->forceFill(['result_payload' => $raw])->save();
        $saved->forceFill(['after_data' => $after])->save();
        $saved->forceFill(['after_data' => [...$after, 'name' => 'Không khớp gốc']])->save();
        $this->assertUnproven($prepared, 'typed-original');
        $saved->forceFill(['after_data' => $after, 'before_data' => ['unexpected' => true]])->save();
        $this->assertUnproven($prepared, 'typed-original');
        $saved->forceFill(['before_data' => []])->save();
        $done = AuditLog::query()->where('request_key', 'typed-original')->where('action', 'command.completed')->sole();
        $extra = $done->replicate();
        $extra->id = (string) Str::uuid();
        $extra->save();
        $this->assertUnproven($prepared, 'typed-original');
        $extra->delete();
        $this->recover($prepared, 'typed-original')->assertOk()->assertExactJson($original);
        $update = $this->prepare(['type' => 'ADJUSTMENT', 'version' => 1], 'update', $original['document_id']);
        $second = $this->write($update, 'typed-update')->assertOk()->json();
        $updateAudit = AuditLog::query()->where('request_key', 'typed-update')->where('action', 'catalog.reasons.saved')->sole();
        $updateBefore = $updateAudit->before_data;
        $updateAudit->forceFill(['before_data' => [...$updateBefore, 'version' => 99]])->save();
        $this->assertUnproven($update, 'typed-update');
        $updateAudit->forceFill(['before_data' => $updateBefore])->save();
        $this->recover($update, 'typed-update')->assertOk()->assertExactJson($second);
        // Deliberate current-metadata corruption must not certify an original
        // version that is newer than the surviving native Reason row.
        Reason::query()->whereKey($original['document_id'])->update(['version' => 1]);
        $this->assertUnproven($update, 'typed-update');
        Reason::query()->whereKey($original['document_id'])->update(['version' => 2]);
        $this->recover($update, 'typed-update')->assertOk()->assertExactJson($second);
        $this->assertSame($before['reasons'], Reason::query()->count());
        $this->assertSame($before['request_results'] + 1, RequestResult::query()->count());
        $this->assertSame($before['audit_logs'] + 2, AuditLog::query()->count());
    }

    public function test_report_snapshot_and_final_primary_actor_assignment_and_pending_result_permissions_fail_closed(): void
    {
        $this->reason(['code' => 'SNAP-1']);
        $this->actingAs($this->manager, 'web');
        $fired = false;
        DB::listen(function (QueryExecuted $q) use (&$fired): void {
            if (! $fired && $q->connectionName === 'mysql_report' && str_contains($q->sql, 'reasons')) {
                $fired = true;
                $this->reason(['code' => 'SNAP-2']);
            }
        });
        $snapshot = $this->data();
        $this->assertTrue($fired);
        $this->assertSame(1, $snapshot['pagination']['total']);
        $this->assertSame(['SNAP-1'], array_column($snapshot['reasons'], 'code'));
        $this->assertSame(2, $this->data()['pagination']['total']);
        $site = Site::factory()->create();
        $reader = $this->actorWith(['catalog.view'], [$site]);
        $this->actingAs($reader, 'web');
        $revoked = false;
        DB::listen(function (QueryExecuted $q) use (&$revoked, $reader): void {
            if (! $revoked && $q->connectionName === 'mysql_report' && str_contains($q->sql, 'reasons')) {
                $revoked = true;
                $reader->sites()->detach();
            }
        });
        $this->getJson('/crm/reasons/data')->assertForbidden();
        $this->assertTrue($revoked);
        $this->actingAs($this->manager, 'web');
        $prepared = $this->prepare(['code' => 'PENDING-ACL']);
        RequestResult::query()->create(['operation' => self::OPERATION, 'request_key' => 'pending-acl',
            'actor_user_id' => $this->manager->id, 'site_id' => null, 'payload_hash' => $prepared['input_hash']]);
        $deactivated = false;
        $manager = $this->manager;
        DB::listen(function (QueryExecuted $q) use (&$deactivated, $manager): void {
            if (! $deactivated && $q->connectionName === 'mysql_report' && str_contains($q->sql, 'request_results')) {
                $deactivated = true;
                $manager->forceFill(['is_active' => false])->save();
            }
        });
        $this->recover($prepared, 'pending-acl')->assertForbidden()->assertJsonMissingPath('status');
        $this->assertTrue($deactivated);

        // Revoke at the last primary scope read. Even a filter that throws before
        // the report model runs must get a final fresh permission check.
        $invalidFilterActor = $this->actorWith(['catalog.manage']);
        $this->actingAs($invalidFilterActor, 'web');
        $invalidFilterRevoked = false;
        DB::listen(function (QueryExecuted $q) use (&$invalidFilterRevoked, $invalidFilterActor): void {
            if (! $invalidFilterRevoked && $q->connectionName === 'mysql' && str_contains($q->sql, 'user_sites')) {
                $invalidFilterRevoked = true;
                $invalidFilterActor->roles()->sole()->permissions()->detach();
            }
        });
        $this->getJson('/crm/reasons/data?search=unsupported')->assertForbidden()->assertJsonMissingPath('reasons');
        $this->assertTrue($invalidFilterRevoked);
    }

    /** @param array<string,mixed> $changes */
    private function reason(array $changes = []): Reason
    {
        $number = ++$this->sequence;
        $saved = app(SaveCatalogEntry::class)->handle($this->manager, CatalogKind::Reasons,
            $this->body(['code' => 'FIX-'.str_pad((string) $number, 3, '0', STR_PAD_LEFT), ...$changes]), 'st021-fixture-'.$number);

        return Reason::query()->findOrFail($saved['document_id']);
    }

    /** @param array<string,mixed> $changes @return array<string,mixed> */
    private function body(array $changes = []): array
    {
        return [...['code' => 'LD-ST021', 'name' => 'Lý do kiểm tra ST021', 'type' => 'WASTE', 'is_active' => true], ...$changes];
    }

    /** @param array<string,mixed> $changes @return array<string,mixed> */
    private function intent(array $changes = [], string $mode = 'create', ?string $id = null): array
    {
        return ['schema' => 1, 'mode' => $mode, 'target_id' => $id, 'body' => $this->body($changes)];
    }

    /** @param array<string,mixed> $changes @return array<string,mixed> */
    private function prepare(array $changes = [], string $mode = 'create', ?string $id = null): array
    {
        return $this->postJson('/crm/reasons/save-intent', $this->intent($changes, $mode, $id))->assertOk()->json();
    }

    /** @param array<string,mixed> $prepared */
    private function write(array $prepared, string $key): TestResponse
    {
        return $prepared['mode'] === 'create'
            ? $this->postJson('/api/office/v1/reasons', $prepared['body'], ['Idempotency-Key' => $key])
            : $this->putJson('/api/office/v1/reasons/'.$prepared['target_id'], $prepared['body'], ['Idempotency-Key' => $key]);
    }

    /** @param array<string,mixed> $prepared @param array<string,mixed> $extra */
    private function recoveryUrl(array $prepared, string $key, array $extra = []): string
    {
        return '/crm/reasons/save-result?'.http_build_query(['request_key' => $key, 'mode' => $prepared['mode'],
            'expected_input_hash' => $prepared['input_hash'], ...($prepared['mode'] === 'update' ? [
                'target_id' => $prepared['target_id'], 'expected_version' => $prepared['body']['version'],
            ] : []), ...$extra]);
    }

    /** @param array<string,mixed> $prepared */
    private function recover(array $prepared, string $key): TestResponse
    {
        return $this->getJson($this->recoveryUrl($prepared, $key));
    }

    /** @param array<string,mixed> $prepared */
    private function assertUnproven(array $prepared, string $key): void
    {
        $this->recover($prepared, $key)->assertUnprocessable()->assertJsonPath('code', 'REASON_SAVE_RESULT_UNPROVEN')
            ->assertJsonMissingPath('entry')->assertJsonMissingPath('document_id');
    }

    /** @param array<string,mixed> $filters */
    private function dataUrl(array $filters = []): string
    {
        return '/crm/reasons/data?'.http_build_query($filters);
    }

    /** @param array<string,mixed> $filters @return array<string,mixed> */
    private function data(array $filters = []): array
    {
        return $this->getJson($this->dataUrl($filters))->assertOk()->json();
    }

    private function claim(string $key): RequestResult
    {
        return RequestResult::query()->where('operation', self::OPERATION)->where('request_key', $key)->sole();
    }

    /** @param array<string,mixed> $body */
    private function nativeHash(?string $id, array $body): string
    {
        return app(CanonicalPayload::class)->hash(['site_id' => null, 'payload' => ['id' => $id,
            'fields' => array_diff_key($body, ['version' => true]), 'version' => $body['version'] ?? null, 'confirm_duplicate_phone' => false]]);
    }

    /** @return array<string,int> */
    private function protectedCounts(): array
    {
        $counts = [];
        foreach (['reasons', 'products', 'attachments', 'request_results', 'audit_logs', 'stock_events', 'stock_movements', 'stock_balances',
            'lots', 'lot_cost_versions', 'lot_sale_price_suggestions', 'sales', 'cash_events', 'customer_site_accounts', 'receivable_entries'] as $table) {
            $counts[$table] = DB::table($table)->count();
        }

        return $counts;
    }
}
