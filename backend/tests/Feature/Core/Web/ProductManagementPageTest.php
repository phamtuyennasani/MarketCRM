<?php

declare(strict_types=1);

namespace Tests\Feature\Core\Web;

use App\Models\Attachment;
use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Product;
use App\Models\RequestResult;
use App\Models\Site;
use App\Models\User;
use App\Modules\Catalog\CatalogKind;
use App\Modules\Catalog\SaveCatalogEntry;
use App\Support\Clock\Clock;
use App\Support\Commands\CanonicalPayload;
use DateTimeImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Core\Catalog\CatalogTestCase;
use Tests\Unit\Shared\FrozenClock;

/** Metadata-only ST020. Native commands supply all writer/recovery fixtures. */
final class ProductManagementPageTest extends CatalogTestCase
{
    private const OPERATION = 'catalog.products.save';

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

    public function test_global_manager_and_assigned_historical_reader_share_metadata_without_implicit_selection_or_extra_grants(): void
    {
        $product = $this->product();
        $this->get('/crm/products/manage')->assertRedirect('/login');
        $this->getJson('/crm/products/management-data')->assertUnauthorized();
        $this->actingAs($this->manager, 'web');
        $this->assertSame(0, $this->manager->sites()->count());
        $this->get('/crm/products/manage')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->component('Crm/ProductManagement')->where('user.id', $this->manager->id)->where('isCreate', false)
            ->where('initialFilters.product_id', null));
        $this->get('/crm/products/create')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('isCreate', true));
        $this->assertNull($this->data()['selected_product']);
        $this->get('/crm/products/'.strtoupper($product->id))->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->where('initialFilters.product_id', $product->id));
        $site = Site::factory()->create(['is_active' => false]);
        $reader = $this->actorWith(['catalog.view'], [$site]);
        $this->actingAs($reader, 'web');
        $read = $this->data(['product_id' => $product->id]);
        $this->assertFalse($read['capabilities']['manage']);
        $this->assertSame($product->id, $read['selected_product']['id']);
        $this->assertSame([$site->id], $read['scope']['catalog_site_ids']);
        $this->get('/crm/products/'.$product->id)->assertOk();
        $this->get('/crm/products/create')->assertForbidden();
        $this->postJson('/crm/products/save-intent', $this->intent())->assertForbidden();
        $reader->sites()->detach();
        $this->getJson('/crm/products/management-data')->assertForbidden();
        foreach (['identity.manage', 'stock.view', 'costs.view', 'customers.manage'] as $permission) {
            $this->actingAs($this->actorWith([$permission], [$site]), 'web')->getJson('/crm/products/management-data')->assertForbidden();
        }
    }

    public function test_literal_filters_paging_and_exact_selection_do_not_leak_unrequested_product_fields(): void
    {
        $first = $this->product(['code' => 'A01', 'name' => 'Cà rốt %_ · Đỏ', 'category' => 'Rau %_', 'is_active' => false]);
        $this->product(['code' => 'A02', 'name' => 'Cà rốt thường', 'category' => 'Rau xanh']);
        $third = $this->product(['code' => 'A03', 'name' => 'Bí đỏ', 'category' => null]);
        $this->product(['code' => 'A04', 'name' => 'Đậu bắp', 'category' => 'Rau %_']);
        $this->actingAs($this->manager, 'web');
        $before = $this->protectedCounts();
        $all = $this->data();
        $this->assertSame(['page' => 1, 'last_page' => 2, 'total' => 4, 'per_page' => 2], $all['pagination']);
        $this->assertSame(['A01', 'A02'], array_column($all['products'], 'code'));
        $filtered = $this->data(['search' => '%_', 'product_id' => $third->id]);
        $this->assertSame([$first->id], array_column($filtered['products'], 'id'));
        $this->assertSame($third->id, $filtered['selected_product']['id']);
        $this->assertNull($filtered['selected_product']['category']);
        $this->assertSame(2, $this->data(['category' => 'Rau %_'])['pagination']['total']);
        $this->assertSame(4, $this->data(['category' => '  '])['pagination']['total']);
        $this->assertSame(2, $this->data(['page' => 999])['pagination']['page']);
        foreach ($all['products'] as $row) {
            $this->assertCount(11, $row);
            foreach (['purchase_price', 'unit_cost', 'stock_qty', 'gross_margin', 'notes', 'type', 'supplier'] as $hidden) {
                $this->assertArrayNotHasKey($hidden, $row);
            }
        }
        foreach ([['active' => 'all'], ['site_id' => (string) Str::uuid()], ['per_page' => 2], ['page' => '1.5'], ['page' => 0],
            ['page' => 1000001], ['search' => str_repeat('a', 101)], ['category' => str_repeat('b', 101)], ['product_id' => 'bad']] as $bad) {
            $this->getJson($this->dataUrl($bad))->assertUnprocessable();
        }
        $this->getJson($this->dataUrl(['product_id' => (string) Str::uuid()]))->assertNotFound();
        $this->get('/crm/products/'.Str::uuid())->assertNotFound();
        $this->assertSame($before, $this->protectedCounts());
    }

    public function test_category_lookup_is_bounded_literal_and_paginated_with_no_truncated_global_source(): void
    {
        foreach (range(1, 22) as $n) {
            $this->product(['code' => 'CAT-'.str_pad((string) $n, 2, '0', STR_PAD_LEFT), 'category' => 'Nhóm '.str_pad((string) $n, 2, '0', STR_PAD_LEFT)]);
        }
        $this->product(['category' => 'Nhóm 01']);
        $this->product(['category' => 'Dấu %_']);
        $this->product(['category' => null]);
        $this->actingAs($this->manager, 'web');
        $first = $this->getJson('/crm/products/categories')->assertOk()->json();
        $this->assertSame(23, $first['pagination']['total']);
        $this->assertSame(20, $first['pagination']['per_page']);
        $this->assertCount(20, $first['rows']);
        $this->getJson('/crm/products/categories?page=2')->assertOk()->assertJsonCount(3, 'rows');
        $literal = $this->getJson('/crm/products/categories?search='.rawurlencode('%_'))->assertOk()->json();
        $this->assertSame([['value' => 'Dấu %_', 'label' => 'Dấu %_']], $literal['rows']);
        foreach (['per_page=20', 'site_id='.Str::uuid(), 'page=0', 'search='.str_repeat('x', 101)] as $query) {
            $this->getJson('/crm/products/categories?'.$query)->assertUnprocessable();
        }

        // Query-only metadata boundary fixture: no fabricated stock/claim proof.
        $remaining = 20001 - Product::query()->count();
        for ($offset = 0; $offset < $remaining; $offset += 1000) {
            $rows = [];
            foreach (range($offset, min($remaining - 1, $offset + 999)) as $n) {
                $rows[] = ['id' => (string) Str::uuid(), 'code' => 'BOUND-'.str_pad((string) $n, 6, '0', STR_PAD_LEFT),
                    'name' => 'Nguồn metadata giới hạn', 'unit' => 'kg', 'is_active' => true, 'version' => 1];
            }
            Product::query()->insert($rows);
        }
        $before = $this->protectedCounts();
        $this->getJson('/crm/products/categories')->assertUnprocessable()->assertJsonPath('code', 'PRODUCT_MANAGEMENT_SOURCE_LIMIT');
        $this->getJson($this->dataUrl(['search' => 'no match']))->assertUnprocessable()->assertJsonPath('code', 'PRODUCT_MANAGEMENT_SOURCE_LIMIT');
        $this->assertSame($before, $this->protectedCounts());
    }

    public function test_prepare_normalizes_exact_six_fields_and_native_global_crud_replays_without_inventory_or_finance_writes(): void
    {
        $this->actingAs($this->manager, 'web');
        $before = $this->protectedCounts();
        $prepared = $this->prepare(['code' => '  rau-20 ', 'name' => ' Cà rốt '."\u{2028}".' đỏ ', 'category' => '  ']);
        $this->assertSame('RAU-20', $prepared['body']['code']);
        $this->assertSame('Cà rốt '."\u{2028}".' đỏ', $prepared['body']['name']);
        $this->assertNull($prepared['body']['category']);
        $this->assertCount(6, $prepared['body']);
        $this->assertSame($before, $this->protectedCounts());
        $this->assertSame($this->nativeHash(null, $prepared['body']), $prepared['input_hash']);
        foreach ([['code' => '-BAD'], ['name' => ' '], ['category' => str_repeat('c', 101)], ['unit' => 'box'],
            ['is_active' => 1], ['image_attachment_id' => 'bad'], ['confirm_duplicate_phone' => false], ['purchase_price' => '1']] as $bad) {
            $this->postJson('/crm/products/save-intent', $this->intent($bad))->assertUnprocessable();
        }
        $missing = $this->intent();
        unset($missing['body']['category']);
        $this->postJson('/crm/products/save-intent', $missing)->assertUnprocessable();
        $this->postJson('/crm/products/save-intent?site_id='.Str::uuid(), $this->intent())->assertUnprocessable();
        $created = $this->write($prepared, 'product-original')->assertOk()->json();
        $this->assertCount(8, $created);
        $this->assertCount(11, $created['entry']);
        $this->assertNull($created['site_id']);
        $this->assertSame(1, $created['version']);
        $this->assertSame($prepared['input_hash'], $this->claim('product-original')->payload_hash);
        $this->write($prepared, 'product-original')->assertOk()->assertExactJson($created);
        $update = $this->prepare(['name' => 'Ngừng sử dụng', 'is_active' => false, 'version' => 1], 'update', strtoupper($created['document_id']));
        $this->assertSame($created['document_id'], $update['target_id']);
        $this->write($update, 'product-update')->assertOk()->assertJsonPath('status', 'INACTIVE')->assertJsonPath('version', 2);
        $this->write($update, 'product-stale')->assertConflict()->assertJsonPath('code', 'CATALOG_VERSION_CONFLICT');
        $this->write($this->prepare(['name' => 'Khác nội dung']), 'product-original')->assertConflict()->assertJsonPath('code', 'REQUEST_KEY_CONFLICT');
        foreach ([0, '1', 4294967296] as $version) {
            $this->postJson('/crm/products/save-intent', $this->intent(['version' => $version], 'update', $created['document_id']))->assertUnprocessable();
        }
        $after = $this->protectedCounts();
        foreach (array_diff_key($before, ['products' => true, 'request_results' => true, 'audit_logs' => true]) as $table => $count) {
            $this->assertSame($count, $after[$table], $table);
        }
        $this->assertSame($before['products'] + 1, $after['products']);
        $this->assertSame($before['request_results'] + 2, $after['request_results']);
        $this->assertSame($before['audit_logs'] + 4, $after['audit_logs']);
    }

    public function test_original_image_entry_recovery_keeps_raw_audits_immutable_after_later_remove_and_write_grant_loss(): void
    {
        Storage::fake('local');
        $this->actingAs($this->manager, 'web');
        $image = $this->post('/api/office/v1/attachments', ['image' => UploadedFile::fake()->image('carrot.png', 12, 12)],
            ['Accept' => 'application/json', 'Idempotency-Key' => 'product-image-fixture'])->assertOk()->json();
        $id = $image['attachment_id'];
        $prepared = $this->prepare(['image_attachment_id' => $id]);
        $original = $this->write($prepared, 'product-with-image')->assertOk()->json();
        $raw = $this->claim('product-with-image')->result_payload;
        $this->assertStringContainsString('/api/v1/attachments/'.$id, $raw['entry']['image_url']);
        $this->assertStringContainsString('/api/office/v1/attachments/'.$id, $original['entry']['image_url']);
        $this->recover($prepared, 'product-with-image')->assertOk()->assertExactJson($original);
        $otherManager = $this->actorWith(['catalog.manage']);
        $this->actingAs($otherManager, 'web');
        $keep = $this->prepare(['image_attachment_id' => $id, 'version' => 1], 'update', $original['document_id']);
        $this->write($keep, 'product-other-preserves')->assertOk()->assertJsonPath('version', 2);
        $remove = $this->prepare(['image_attachment_id' => null, 'version' => 2], 'update', $original['document_id']);
        $this->write($remove, 'product-other-removes')->assertOk()->assertJsonPath('version', 3);
        $attachment = Attachment::query()->findOrFail($id);
        Storage::disk('local')->assertExists($attachment->path);
        $this->assertSame(1, Attachment::query()->count());
        $this->actingAs($this->manager, 'web');
        $site = Site::factory()->create(['is_active' => false]);
        $this->manager->sites()->attach($site);
        $role = $this->manager->roles()->sole();
        $readPermission = Permission::query()->firstOrCreate(['code' => 'catalog.view'], ['name' => 'Xem danh mục', 'is_site_scoped' => true]);
        $role->permissions()->sync([$readPermission->id]);
        $before = $this->claim('product-with-image')->result_payload;
        $this->recover($prepared, 'product-with-image')->assertOk()->assertExactJson($original);
        $this->assertSame($raw, $before);
        $this->assertSame($raw, $this->claim('product-with-image')->result_payload);
        $this->assertNull($this->data(['product_id' => $original['document_id']])['selected_product']['image_attachment_id']);
        $this->postJson('/crm/products/save-intent', $this->intent())->assertForbidden();
        $this->manager->sites()->detach();
        $this->recover($prepared, 'product-with-image')->assertForbidden();
    }

    public function test_completed_recovery_requires_original_hash_exact_typed_result_and_two_native_audits_with_real_clock_order(): void
    {
        $clock = new class implements Clock
        {
            private DateTimeImmutable $now;

            public function __construct()
            {
                $this->now = new DateTimeImmutable('2026-12-07T08:00:00.123456Z');
            }

            public function now(): DateTimeImmutable
            {
                $current = $this->now;
                $this->now = $this->now->modify('+1 microsecond');

                return $current;
            }
        };
        app()->instance(Clock::class, $clock);
        $this->actingAs($this->manager, 'web');
        $prepared = $this->prepare();
        $original = $this->write($prepared, 'strict-original')->assertOk()->json();
        $claim = $this->claim('strict-original');
        $saved = AuditLog::query()->where('request_key', 'strict-original')->where('action', 'catalog.products.saved')->sole();
        $done = AuditLog::query()->where('request_key', 'strict-original')->where('action', 'command.completed')->sole();
        $this->assertTrue($saved->recorded_at < new DateTimeImmutable($original['posted_at']));
        $this->assertTrue(new DateTimeImmutable($original['posted_at']) < $claim->posted_at);
        $this->assertTrue($claim->posted_at < $done->recorded_at);
        $this->recover($prepared, 'strict-original')->assertOk()->assertExactJson($original);
        $raw = $claim->result_payload;
        foreach ([['status' => false], ['version' => '1'], ['posted_at' => '2026-02-30T08:00:00.123456Z'],
            ['posted_at' => '2020-01-01T00:00:00.000000Z'], ['extra' => 'not native'],
            ['entry' => [...$raw['entry'], 'unit_cost' => '123']], ['entry' => [...$raw['entry'], 'name' => 'Forged coherent value']]] as $tamper) {
            $claim->forceFill(['result_payload' => [...$raw, ...$tamper]])->save();
            $this->recover($prepared, 'strict-original')->assertNotFound();
        }
        $claim->forceFill(['result_payload' => $raw])->save();
        $after = $saved->after_data;
        $saved->forceFill(['after_data' => [...$after, 'image_url' => '/api/office/v1/attachments/'.Str::uuid()]])->save();
        $this->recover($prepared, 'strict-original')->assertNotFound();
        $saved->forceFill(['after_data' => $after, 'before_data' => ['unexpected' => true]])->save();
        $this->recover($prepared, 'strict-original')->assertNotFound();
        $saved->forceFill(['before_data' => []])->save();
        $duplicate = $done->replicate();
        $duplicate->id = (string) Str::uuid();
        $duplicate->save();
        $this->recover($prepared, 'strict-original')->assertNotFound();
        $duplicate->delete();
        $this->recover($prepared, 'strict-original')->assertOk();
        $this->getJson($this->recoveryUrl($prepared, 'strict-original', ['expected_input_hash' => str_repeat('0', 64)]))
            ->assertConflict()->assertJsonMissingPath('entry');
    }

    public function test_pending_missing_cross_owner_and_global_scope_recovery_are_readonly_and_recheck_every_outcome(): void
    {
        $this->actingAs($this->manager, 'web');
        $prepared = $this->prepare();
        $this->recover($prepared, 'missing')->assertNotFound()->assertJsonMissingPath('entry');
        $pending = RequestResult::query()->create(['operation' => self::OPERATION, 'request_key' => 'pending',
            'actor_user_id' => $this->manager->id, 'site_id' => null, 'payload_hash' => $prepared['input_hash']]);
        $before = $this->protectedCounts();
        $this->recover($prepared, 'pending')->assertStatus(202)->assertExactJson(['operation' => self::OPERATION,
            'request_key' => 'pending', 'site_id' => null, 'status' => 'PROCESSING']);
        $this->assertSame($before, $this->protectedCounts());
        $this->getJson($this->recoveryUrl($prepared, 'pending', ['site_id' => (string) Str::uuid()]))->assertUnprocessable();
        $this->getJson($this->recoveryUrl($prepared, 'pending', ['confirm_duplicate_phone' => '0']))->assertUnprocessable();
        $this->getJson($this->recoveryUrl($prepared, 'pending', ['target_id' => (string) Str::uuid()]))->assertUnprocessable();
        $other = $this->actorWith(['catalog.manage']);
        $this->actingAs($other, 'web');
        $this->recover($prepared, 'pending')->assertNotFound();
        $this->actingAs($this->manager, 'web');
        $pending->forceFill(['result_reference' => (string) Str::uuid()])->save();
        $this->recover($prepared, 'pending')->assertNotFound();
        $pending->forceFill(['result_reference' => null])->save();
        $fired = false;
        $manager = $this->manager;
        DB::listen(function (QueryExecuted $q) use (&$fired, $manager): void {
            if (! $fired && $q->connectionName === 'mysql_report' && str_contains($q->sql, 'request_results')) {
                $fired = true;
                $manager->roles()->sole()->permissions()->detach();
            }
        });
        $this->recover($prepared, 'pending')->assertForbidden();
        $this->assertTrue($fired);
        $this->assertSame($before, $this->protectedCounts());
    }

    public function test_one_read_snapshot_is_coherent_and_final_primary_permissions_and_actor_state_fail_closed(): void
    {
        $this->product(['code' => 'SNAP-1']);
        $this->actingAs($this->manager, 'web');
        $fired = false;
        DB::listen(function (QueryExecuted $q) use (&$fired): void {
            if (! $fired && $q->connectionName === 'mysql_report' && str_contains($q->sql, 'products')) {
                $fired = true;
                $this->product(['code' => 'SNAP-2']);
            }
        });
        $captured = $this->data();
        $this->assertTrue($fired);
        $this->assertSame(1, $captured['pagination']['total']);
        $this->assertSame(['SNAP-1'], array_column($captured['products'], 'code'));
        $this->assertSame(2, $this->data()['pagination']['total']);
        $site = Site::factory()->create();
        $reader = $this->actorWith(['catalog.view'], [$site]);
        $this->actingAs($reader, 'web');
        $revoked = false;
        DB::listen(function (QueryExecuted $q) use (&$revoked, $reader): void {
            if (! $revoked && $q->connectionName === 'mysql_report' && str_contains($q->sql, 'products')) {
                $revoked = true;
                $reader->sites()->detach();
            }
        });
        $this->getJson('/crm/products/management-data')->assertForbidden();
        $this->assertTrue($revoked);
        $this->actingAs($this->manager, 'web');
        $deactivated = false;
        $manager = $this->manager;
        DB::listen(function (QueryExecuted $q) use (&$deactivated, $manager): void {
            if (! $deactivated && $q->connectionName === 'mysql_report' && str_contains($q->sql, 'products')) {
                $deactivated = true;
                $manager->forceFill(['is_active' => false])->save();
            }
        });
        $this->getJson('/crm/products/categories')->assertForbidden();
        $this->assertTrue($deactivated);
    }

    /** @param array<string,mixed> $changes */
    private function product(array $changes = []): Product
    {
        $number = ++$this->sequence;
        $saved = app(SaveCatalogEntry::class)->handle($this->manager, CatalogKind::Products,
            $this->body(['code' => 'FIX-'.str_pad((string) $number, 3, '0', STR_PAD_LEFT), ...$changes]), 'st020-fixture-'.$number);

        return Product::query()->findOrFail($saved['document_id']);
    }

    /** @param array<string,mixed> $changes @return array<string,mixed> */
    private function body(array $changes = []): array
    {
        return [...['code' => 'SP-ST020', 'name' => 'Sản phẩm ST020', 'category' => 'Rau củ', 'image_attachment_id' => null,
            'unit' => 'kg', 'is_active' => true], ...$changes];
    }

    /** @param array<string,mixed> $changes @return array<string,mixed> */
    private function intent(array $changes = [], string $mode = 'create', ?string $id = null): array
    {
        return ['schema' => 1, 'mode' => $mode, 'target_id' => $id, 'body' => $this->body($changes)];
    }

    /** @param array<string,mixed> $changes @return array<string,mixed> */
    private function prepare(array $changes = [], string $mode = 'create', ?string $id = null): array
    {
        return $this->postJson('/crm/products/save-intent', $this->intent($changes, $mode, $id))->assertOk()->json();
    }

    /** @param array<string,mixed> $prepared */
    private function write(array $prepared, string $key): TestResponse
    {
        return $prepared['mode'] === 'create'
            ? $this->postJson('/api/office/v1/products', $prepared['body'], ['Idempotency-Key' => $key])
            : $this->putJson('/api/office/v1/products/'.$prepared['target_id'], $prepared['body'], ['Idempotency-Key' => $key]);
    }

    /** @param array<string,mixed> $prepared @param array<string,mixed> $extra */
    private function recoveryUrl(array $prepared, string $key, array $extra = []): string
    {
        return '/crm/products/save-result?'.http_build_query(['request_key' => $key, 'mode' => $prepared['mode'],
            'expected_input_hash' => $prepared['input_hash'], ...($prepared['mode'] === 'update' ? [
                'target_id' => $prepared['target_id'], 'expected_version' => $prepared['body']['version'],
            ] : []), ...$extra]);
    }

    /** @param array<string,mixed> $prepared */
    private function recover(array $prepared, string $key): TestResponse
    {
        return $this->getJson($this->recoveryUrl($prepared, $key));
    }

    /** @param array<string,mixed> $filters */
    private function dataUrl(array $filters = []): string
    {
        return '/crm/products/management-data?'.http_build_query($filters);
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
        foreach (['products', 'attachments', 'request_results', 'audit_logs', 'stock_events', 'stock_movements', 'stock_balances',
            'lots', 'lot_cost_versions', 'lot_sale_price_suggestions', 'sales', 'cash_events', 'customer_site_accounts', 'receivable_entries'] as $table) {
            $counts[$table] = DB::table($table)->count();
        }

        return $counts;
    }
}
