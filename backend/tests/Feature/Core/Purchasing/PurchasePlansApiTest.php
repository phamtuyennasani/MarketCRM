<?php

namespace Tests\Feature\Core\Purchasing;

use App\Models\Permission;
use App\Models\Product;
use App\Models\PurchasePlan;
use App\Models\PurchasePlanLine;
use App\Models\Role;
use App\Models\Site;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Clock\Clock;
use App\Support\Database\TestDatabaseGuard;
use Database\Seeders\PermissionSeeder;
use DateTimeImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\AuthenticatesApiDevice;
use Tests\Support\UsesCommittedTransferDatabase;
use Tests\Unit\Shared\FrozenClock;

class PurchasePlansApiTest extends TestCase
{
    use AuthenticatesApiDevice;
    use DatabaseMigrations, UsesCommittedTransferDatabase {
        UsesCommittedTransferDatabase::runDatabaseMigrations insteadof DatabaseMigrations;
    }

    private Site $site;

    private Supplier $supplier;

    private Product $product;

    protected function beforeRefreshingDatabase(): void
    {
        app(TestDatabaseGuard::class)->assertSafe();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-02T10:00:00.123456Z')));
        $this->site = Site::factory()->create(['opening_status' => 'READY_TO_OPERATE', 'ready_at' => app(Clock::class)->now()]);
        $this->supplier = Supplier::factory()->create(['name' => 'Nhà cung cấp riêng']);
        $this->product = Product::factory()->create();
    }

    public function test_create_update_send_copy_cancel_and_close_short_use_real_commands_without_stock_writes(): void
    {
        $manager = $this->actor(['purchase-plans.view', 'purchase-plans.manage', 'suppliers.view', 'costs.view', 'costs.manage']);
        $this->authenticateApiDevice($manager);
        $data = $this->input();
        $saved = $this->postJson('/api/v1/purchase-plans', $data, ['Idempotency-Key' => 'plan-create'])->assertOk()
            ->assertJsonPath('operation', 'purchasing.purchase-plan.save')->assertJsonPath('status', 'DRAFT')->assertJsonPath('version', 1)->json();
        $id = $saved['document_id'];
        $this->assertArrayNotHasKey('optional_expected_cost', $saved);
        $this->getJson('/api/v1/purchase-plans/'.$id)->assertOk()->assertJsonPath('data.lines.0.planned_qty', '100.250')
            ->assertJsonPath('data.lines.0.optional_expected_cost', '12345.6789')->assertJsonPath('data.supplier.id', $this->supplier->id);
        $this->putJson('/api/v1/purchase-plans/'.$id, [...$data, 'version' => 1, 'notes' => 'Đã kiểm tra', 'request_key' => 'plan-update'])
            ->assertOk()->assertJsonPath('version', 2)->assertJsonPath('site_id', $this->site->id);
        $this->postJson('/api/v1/purchase-plans/'.$id.'/send', ['site_id' => $this->site->id, 'version' => 2, 'request_key' => 'plan-send'])
            ->assertOk()->assertJsonPath('operation', 'purchasing.purchase-plan.send')->assertJsonPath('status', 'SENT')->assertJsonPath('version', 3);
        $copy = $this->postJson('/api/v1/purchase-plans/'.$id.'/copy', ['site_id' => $this->site->id, 'version' => 3,
            'code' => 'PP-COPY', 'expected_date' => '2026-12-04', 'request_key' => 'plan-copy'])->assertOk()
            ->assertJsonPath('source_document_id', $id)->assertJsonPath('status', 'DRAFT')->json('document_id');
        $this->postJson('/api/v1/purchase-plans/'.$copy.'/cancel', ['site_id' => $this->site->id, 'version' => 1,
            'reason' => 'Không đặt bản sao.', 'request_key' => 'plan-cancel'])->assertOk()->assertJsonPath('status', 'CANCELLED');
        $this->postJson('/api/v1/purchase-plans/'.$id.'/close-short', ['site_id' => $this->site->id, 'version' => 3,
            'reason' => 'Nhà cung cấp xác nhận không giao phần còn lại.', 'request_key' => 'plan-close'])->assertOk()
            ->assertJsonPath('operation', 'purchasing.purchase-plan.close-short')->assertJsonPath('status', 'CLOSED_SHORT');
        $this->assertDatabaseCount('purchase_plans', 2);
        foreach (['goods_receipts', 'lots', 'stock_events', 'stock_movements', 'stock_balances'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_header_and_body_keys_replay_and_conflicting_payload_does_not_create_a_second_plan(): void
    {
        $this->authenticateApiDevice($this->actor(['purchase-plans.view', 'purchase-plans.manage', 'suppliers.view', 'costs.manage']));
        $data = $this->input();
        $first = $this->postJson('/api/v1/purchase-plans', $data, ['Idempotency-Key' => 'replay-plan'])->assertOk()->json();
        $this->assertEquals($first, $this->postJson('/api/v1/purchase-plans', [...$data, 'request_key' => 'replay-plan'])->assertOk()->json());
        $this->postJson('/api/v1/purchase-plans', [...$data, 'code' => 'DIFFERENT'], ['Idempotency-Key' => 'replay-plan'])
            ->assertConflict()->assertJsonPath('code', 'REQUEST_KEY_CONFLICT');
        $this->assertDatabaseCount('purchase_plans', 1);
        $this->assertDatabaseCount('purchase_plan_lines', 1);
        $this->assertDatabaseCount('request_results', 1);
    }

    public function test_key_transport_rejects_missing_query_only_or_mismatching_keys_before_creating_data(): void
    {
        $this->authenticateApiDevice($this->actor(['purchase-plans.view', 'purchase-plans.manage', 'suppliers.view', 'costs.manage']));
        $data = $this->input();
        $this->postJson('/api/v1/purchase-plans', $data)->assertUnprocessable();
        $this->postJson('/api/v1/purchase-plans?request_key=query-only', $data)->assertUnprocessable();
        $this->postJson('/api/v1/purchase-plans', [...$data, 'request_key' => 'body'], ['Idempotency-Key' => 'header'])->assertUnprocessable();
        $this->postJson('/api/v1/purchase-plans', [...$data, 'request_key' => ['invalid']])->assertUnprocessable();
        $this->assertDatabaseCount('purchase_plans', 0);
        $this->assertDatabaseCount('request_results', 0);
    }

    public function test_receipt_reader_can_open_assigned_plans_without_supplier_or_cost_fields(): void
    {
        $plan = $this->plan();
        $other = $this->plan(['site_id' => Site::factory()->create()->id]);
        $this->authenticateApiDevice($this->actor(['goods-receipts.create']));
        $response = $this->getJson('/api/v1/purchase-plans/'.$plan->id)->assertOk()
            ->assertJsonPath('data.permissions.manage', false)->assertJsonPath('data.permissions.receive', true)
            ->assertJsonPath('data.lines.0.proposed_sale_price', '20000.0000')->assertJsonPath('data.lines.0.remaining_qty', '100.250');
        foreach (['supplier_id', 'supplier'] as $field) {
            $this->assertArrayNotHasKey($field, $response->json('data'));
        }
        $this->assertArrayNotHasKey('optional_expected_cost', $response->json('data.lines.0'));
        $this->assertStringNotContainsString($this->supplier->name, $response->getContent());
        $this->assertStringNotContainsString('12345.6789', $response->getContent());
        $this->getJson('/api/v1/purchase-plans?site_id='.$this->site->id)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $plan->id)->assertJsonPath('pagination.total', 1);
        $this->getJson('/api/v1/purchase-plans/'.$other->id)->assertForbidden();
        $this->getJson('/api/v1/purchase-plans?site_id='.$other->site_id)->assertForbidden();
        $this->getJson('/api/v1/purchase-plans?site_id='.$this->site->id.'&supplier_id='.$this->supplier->id)->assertForbidden();
        $this->postJson('/api/v1/purchase-plans/'.$plan->id.'/cancel', ['site_id' => $this->site->id, 'version' => 1,
            'reason' => 'Không được hủy', 'request_key' => 'reader-cancel'])->assertForbidden();
    }

    public function test_plan_read_permission_does_not_follow_manage_or_other_site_assignments_implicitly(): void
    {
        $plan = $this->plan();
        $this->authenticateApiDevice($this->actor(['purchase-plans.manage']));
        $this->getJson('/api/v1/purchase-plans/'.$plan->id)->assertForbidden();
        $this->getJson('/api/v1/purchase-plans?site_id='.$this->site->id)->assertForbidden();
        $this->authenticateApiDevice($this->actor(['purchase-plans.view'], [Site::factory()->create()]));
        $this->getJson('/api/v1/purchase-plans/'.$plan->id)->assertForbidden();
    }

    public function test_listing_filters_are_allowlisted_and_preserve_pagination_and_literal_search(): void
    {
        $one = $this->plan(['code' => 'PP_100', 'expected_date' => '2026-12-03']);
        $two = $this->plan(['code' => 'PPX100', 'expected_date' => '2026-12-04']);
        $this->plan(['code' => 'OTHER-SITE', 'site_id' => Site::factory()->create()->id]);
        $this->authenticateApiDevice($this->actor(['purchase-plans.view', 'suppliers.view']));
        $base = ['site_id' => $this->site->id];
        $this->getJson('/api/v1/purchase-plans?'.http_build_query([...$base, 'per_page' => 1]))->assertOk()
            ->assertJsonPath('pagination.total', 2)->assertJsonPath('pagination.last_page', 2)->assertJsonPath('data.0.id', $two->id);
        $this->getJson('/api/v1/purchase-plans?'.http_build_query([...$base, 'search' => 'PP_100']))->assertOk()
            ->assertJsonPath('pagination.total', 1)->assertJsonPath('data.0.id', $one->id);
        $this->getJson('/api/v1/purchase-plans?'.http_build_query([...$base, 'expected_to' => '2026-12-03']))->assertOk()
            ->assertJsonPath('pagination.total', 1)->assertJsonPath('data.0.id', $one->id);
        $this->getJson('/api/v1/purchase-plans?'.http_build_query([...$base, 'expected_from' => '2026-12-04', 'product_id' => $this->product->id, 'supplier_id' => $this->supplier->id]))
            ->assertOk()->assertJsonPath('pagination.total', 1)->assertJsonPath('data.0.id', $two->id);
        foreach ([[], [...$base, 'status' => 'UNKNOWN'], [...$base, 'sort' => 'supplier_id'], [...$base, 'per_page' => 101],
            [...$base, 'expected_from' => '2026-02-30'], [...$base, 'expected_from' => '2026-12-04', 'expected_to' => '2026-12-03']] as $filters) {
            $this->getJson('/api/v1/purchase-plans?'.http_build_query($filters))->assertUnprocessable();
        }
    }

    public function test_remaining_quantity_clamps_over_receipt_to_zero_and_decimal_prices_stay_strings(): void
    {
        $plan = $this->plan();
        $plan->lines()->sole()->update(['received_qty' => '100.251']);
        $this->authenticateApiDevice($this->actor(['purchase-plans.view', 'costs.view']));
        $this->getJson('/api/v1/purchase-plans/'.$plan->id)->assertOk()->assertJsonPath('data.lines.0.remaining_qty', '0.000')
            ->assertJsonPath('data.lines.0.planned_qty', '100.250')->assertJsonPath('data.lines.0.received_qty', '100.251')
            ->assertJsonPath('data.lines.0.optional_expected_cost', '12345.6789');
    }

    public function test_detail_uses_one_snapshot_for_header_version_and_line_quantities_during_a_concurrent_receipt(): void
    {
        $plan = $this->plan();
        $changed = false;
        DB::listen(function (QueryExecuted $event) use ($plan, &$changed): void {
            if (! $changed && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'select * from `purchase_plans`')) {
                $changed = true;
                DB::transaction(function () use ($plan): void {
                    PurchasePlan::query()->whereKey($plan->id)->update(['version' => 2, 'status' => 'PARTIAL']);
                    PurchasePlanLine::query()->where('purchase_plan_id', $plan->id)->update(['received_qty' => '10.000']);
                });
            }
        });
        $this->authenticateApiDevice($this->actor(['purchase-plans.view']));
        $this->getJson('/api/v1/purchase-plans/'.$plan->id)->assertOk()->assertJsonPath('data.version', 1)->assertJsonPath('data.status', 'SENT')
            ->assertJsonPath('data.lines.0.received_qty', '0.000')->assertJsonPath('data.lines.0.remaining_qty', '100.250');
        $this->assertTrue($changed);
        $this->getJson('/api/v1/purchase-plans/'.$plan->id)->assertOk()->assertJsonPath('data.version', 2)->assertJsonPath('data.status', 'PARTIAL')
            ->assertJsonPath('data.lines.0.received_qty', '10.000')->assertJsonPath('data.lines.0.remaining_qty', '90.250');
    }

    public function test_history_is_readable_after_site_deactivation_but_requires_a_current_device_and_read_permission(): void
    {
        $plan = $this->plan();
        $actor = $this->actor(['goods-receipts.view']);
        $device = $this->authenticateApiDevice($actor);
        $this->site->update(['is_active' => false]);
        $this->getJson('/api/v1/purchase-plans/'.$plan->id)->assertOk()->assertJsonPath('data.permissions.receive', false);
        $this->getJson('/api/v1/purchase-plans?site_id='.$this->site->id)->assertOk();
        $role = $actor->roles()->sole();
        $role->permissions()->detach();
        $this->getJson('/api/v1/purchase-plans/'.$plan->id)->assertForbidden();
        $device->update(['revoked_at' => app(Clock::class)->now()]);
        $this->getJson('/api/v1/purchase-plans/'.$plan->id)->assertUnauthorized();
    }

    /** @param list<string> $permissions
     * @param  list<Site>|null  $sites
     */
    private function actor(array $permissions, ?array $sites = null): User
    {
        $role = Role::query()->create(['code' => 'api-'.Str::uuid(), 'name' => 'Vai trò API test', 'version' => 1]);
        $role->permissions()->sync(Permission::whereIn('code', $permissions)->pluck('id'));
        $user = User::factory()->create();
        $user->roles()->attach($role);
        $user->sites()->attach(array_map(fn (Site $site) => $site->id, $sites ?? [$this->site]));

        return $user;
    }

    /** @param array<string, mixed> $fields */
    private function plan(array $fields = []): PurchasePlan
    {
        $plan = PurchasePlan::factory()->sent()->create(['site_id' => $this->site->id, 'supplier_id' => $this->supplier->id, ...$fields]);
        PurchasePlanLine::factory()->create(['purchase_plan_id' => $plan->id, 'product_id' => $this->product->id, 'planned_qty' => '100.250',
            'optional_expected_cost' => '12345.6789', 'proposed_sale_price' => '20000.0000']);

        return $plan;
    }

    /** @return array<string, mixed> */
    private function input(): array
    {
        return ['site_id' => $this->site->id, 'supplier_id' => $this->supplier->id, 'code' => 'PP-API', 'expected_date' => '2026-12-03', 'notes' => 'Dự kiến giao ngày mai.',
            'lines' => [['product_id' => $this->product->id, 'planned_qty' => '100.250', 'expected_date' => '2026-12-03',
                'optional_expected_cost' => '12345.6789', 'proposed_sale_price' => '20000.0000', 'notes' => null]]];
    }
}
