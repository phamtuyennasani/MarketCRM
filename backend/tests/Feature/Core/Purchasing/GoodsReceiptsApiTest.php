<?php

namespace Tests\Feature\Core\Purchasing;

use App\Models\Attachment;
use App\Models\BusinessPeriod;
use App\Models\GoodsReceipt;
use App\Models\Lot;
use App\Models\Permission;
use App\Models\Product;
use App\Models\PurchasePlan;
use App\Models\PurchasePlanLine;
use App\Models\Role;
use App\Models\Shift;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Clock\Clock;
use App\Support\Database\TestDatabaseGuard;
use Database\Seeders\PermissionSeeder;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\AuthenticatesApiDevice;
use Tests\Support\UsesCommittedTransferDatabase;
use Tests\Unit\Shared\FrozenClock;

class GoodsReceiptsApiTest extends TestCase
{
    use AuthenticatesApiDevice;
    use DatabaseMigrations, UsesCommittedTransferDatabase {
        UsesCommittedTransferDatabase::runDatabaseMigrations insteadof DatabaseMigrations;
    }

    private Site $site;

    private Shift $shift;

    private PurchasePlan $plan;

    private PurchasePlanLine $line;

    protected function beforeRefreshingDatabase(): void
    {
        app(TestDatabaseGuard::class)->assertSafe();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-02T18:00:00.123456Z')));
        $this->site = Site::factory()->create(['opening_status' => 'READY_TO_OPERATE', 'ready_at' => app(Clock::class)->now()]);
        $period = BusinessPeriod::factory()->active()->create();
        $this->shift = Shift::factory()->create(['site_id' => $this->site->id, 'business_period_id' => $period->id]);
        $supplier = Supplier::factory()->create(['name' => 'Nhà cung cấp riêng của phiếu nhận']);
        $this->plan = PurchasePlan::factory()->sent()->create(['site_id' => $this->site->id, 'supplier_id' => $supplier->id]);
        $this->line = PurchasePlanLine::factory()->create(['purchase_plan_id' => $this->plan->id, 'product_id' => Product::factory()->create()->id,
            'planned_qty' => '100.000', 'optional_expected_cost' => '12345.6789', 'proposed_sale_price' => '20000.0000']);
    }

    public function test_partial_and_follow_up_receipts_post_only_actual_quantities_and_do_not_promote_expected_cost_to_actual(): void
    {
        $this->authenticateApiDevice($this->actor(['goods-receipts.create', 'goods-receipts.view', 'costs.view']));
        $first = $this->postJson('/api/v1/purchase-plans/'.$this->plan->id.'/receive', $this->input('96'), ['Idempotency-Key' => 'receive-96'])->assertOk()
            ->assertJsonPath('operation', 'purchasing.goods-receipt.receive')->assertJsonPath('status', 'POSTED')->assertJsonPath('total_qty', '96.000')
            ->assertJsonPath('plan_status', 'PARTIAL')->assertJsonPath('plan_version', 2)->assertJsonPath('shift_id', $this->shift->id)
            ->assertJsonPath('posted_at', '2026-12-02T18:00:00.123456Z')->json('document_id');
        $this->getJson('/api/v1/goods-receipts/'.$first)->assertOk()->assertJsonPath('data.lines.0.accepted_qty', '96.000')
            ->assertJsonPath('data.lines.0.remaining_before_qty', '100.000')->assertJsonPath('data.lines.0.lot.cost_status', 'PENDING')
            ->assertJsonPath('data.lines.0.lot.unit_cost', null)->assertJsonPath('data.lines.0.lot.fifo_date_estimated', false)
            ->assertJsonPath('data.lines.0.lot.origin_received_at', '2026-12-02T18:00:00.123456Z');
        $this->postJson('/api/v1/purchase-plans/'.$this->plan->id.'/receive', [...$this->input('4'), 'version' => 2, 'request_key' => 'receive-4'])
            ->assertOk()->assertJsonPath('plan_status', 'RECEIVED')->assertJsonPath('plan_version', 3)->assertJsonPath('total_qty', '4.000');
        $this->assertSame('100.000', $this->line->fresh()->received_qty);
        $this->assertEqualsCanonicalizing(['4.000', '96.000'], StockBalance::pluck('qty')->all());
        $this->assertDatabaseCount('goods_receipts', 2);
        $this->assertDatabaseCount('lots', 2);
        $this->assertDatabaseCount('stock_events', 2);
        $this->assertDatabaseCount('stock_movements', 2);
        $this->assertDatabaseCount('lot_cost_versions', 0);
        $this->assertDatabaseCount('lot_sale_price_suggestions', 2);
    }

    public function test_receipt_replay_after_shift_counting_returns_original_result_and_a_new_stale_command_cannot_double_stock(): void
    {
        $this->authenticateApiDevice($this->actor(['goods-receipts.create', 'goods-receipts.view']));
        $input = $this->input('25');
        $first = $this->postJson('/api/v1/purchase-plans/'.$this->plan->id.'/receive', $input, ['Idempotency-Key' => 'same-receipt'])->assertOk()->json();
        $this->shift->update(['status' => 'COUNTING']);
        $replay = $this->postJson('/api/v1/purchase-plans/'.$this->plan->id.'/receive', [...$input, 'request_key' => 'same-receipt'])->assertOk()->json();
        $this->assertEquals($first, $replay);
        $changed = $input;
        $changed['lines'][0]['accepted_qty'] = '50';
        $this->postJson('/api/v1/purchase-plans/'.$this->plan->id.'/receive', [...$changed, 'request_key' => 'same-receipt'])
            ->assertConflict()->assertJsonPath('code', 'REQUEST_KEY_CONFLICT');
        $this->postJson('/api/v1/purchase-plans/'.$this->plan->id.'/receive', [...$input, 'request_key' => 'new-stale-receipt'])->assertConflict();
        $this->assertDatabaseCount('goods_receipts', 1);
        $this->assertDatabaseCount('stock_events', 1);
        $this->assertDatabaseCount('request_results', 1);
        $this->assertSame('25.000', StockBalance::sole()->qty);
    }

    public function test_receipt_readers_get_their_own_lot_projection_without_stock_access_or_supplier_and_cost_leaks(): void
    {
        $writer = $this->actor(['goods-receipts.create', 'goods-receipts.view', 'costs.manage']);
        $this->authenticateApiDevice($writer);
        $input = $this->input('1');
        $input['lines'][0]['unit_cost'] = '8765.4321';
        $id = $this->postJson('/api/v1/purchase-plans/'.$this->plan->id.'/receive', [...$input, 'request_key' => 'priced-receipt'])->assertOk()->json('document_id');
        $this->authenticateApiDevice($this->actor(['goods-receipts.view']));
        $response = $this->getJson('/api/v1/goods-receipts/'.$id)->assertOk()->assertJsonPath('data.plan.id', $this->plan->id)
            ->assertJsonPath('data.lines.0.lot.origin_type', 'SUPPLIER_RECEIPT')->assertJsonPath('data.lines.0.product_id', $this->line->product_id);
        $this->assertArrayNotHasKey('supplier_id', $response->json('data'));
        $this->assertArrayNotHasKey('supplier', $response->json('data'));
        $this->assertArrayNotHasKey('unit_cost', $response->json('data.lines.0.lot'));
        $this->assertArrayNotHasKey('supplier', $response->json('data.lines.0.lot'));
        $this->assertStringNotContainsString('8765.4321', $response->getContent());
        $this->assertStringNotContainsString($this->plan->supplier_id, $response->getContent());
        $lot = Lot::sole();
        $this->getJson('/api/v1/lots/'.$lot->id.'?site_id='.$this->site->id)->assertForbidden();
        $other = Site::factory()->create();
        $this->getJson('/api/v1/goods-receipts?site_id='.$other->id)->assertForbidden();
        $this->authenticateApiDevice($this->actor(['goods-receipts.view'], [$other]));
        $this->getJson('/api/v1/goods-receipts/'.$id)->assertForbidden();
    }

    public function test_receipt_attachment_projection_uses_private_urls_and_never_returns_disk_or_path(): void
    {
        Storage::fake('local');
        $actor = $this->actor(['goods-receipts.create', 'goods-receipts.view']);
        $attachment = Attachment::factory()->create(['owner_user_id' => $actor->id, 'site_id' => $this->site->id, 'purpose' => 'GOODS_RECEIPT_IMAGE']);
        $attachment->update(['path' => 'purchasing/receipt-images/'.$attachment->id.'.png']);
        Storage::disk('local')->put($attachment->path, 'private image bytes');
        $this->authenticateApiDevice($actor);
        $id = $this->postJson('/api/v1/purchase-plans/'.$this->plan->id.'/receive', [...$this->input('1'), 'attachment_ids' => [$attachment->id],
            'request_key' => 'image-receipt'])->assertOk()->json('document_id');
        $response = $this->getJson('/api/v1/goods-receipts/'.$id)->assertOk()->assertJsonCount(1, 'data.attachments');
        $row = $response->json('data.attachments.0');
        $this->assertEqualsCanonicalizing(['id', 'mime_type', 'size', 'url'], array_keys($row));
        $this->assertSame('/api/v1/receipt-images/'.$attachment->id, $row['url']);
        $this->assertStringNotContainsString($attachment->path, $response->getContent());
        $this->get($row['url'])->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_missing_wrong_key_and_client_supplied_business_fields_fail_without_receipt_or_ledger_writes(): void
    {
        $this->authenticateApiDevice($this->actor(['goods-receipts.create', 'goods-receipts.view']));
        $url = '/api/v1/purchase-plans/'.$this->plan->id.'/receive';
        $input = $this->input('1');
        $this->postJson($url, $input)->assertUnprocessable();
        $this->postJson($url.'?request_key=query', $input)->assertUnprocessable();
        $this->postJson($url, [...$input, 'request_key' => 'body'], ['Idempotency-Key' => 'header'])->assertUnprocessable();
        foreach ([['received_at', '2026-12-01T00:00:00Z'], ['lines.0.product_id', $this->line->product_id], ['lines.0.accepted_qty', 1.5]] as $index => [$field, $value]) {
            $invalid = $input;
            data_set($invalid, $field, $value);
            $this->postJson($url, [...$invalid, 'request_key' => 'invalid-receipt-'.$index])->assertUnprocessable()
                ->assertJsonPath('code', 'VALIDATION_ERROR');
        }
        foreach (['goods_receipts', 'lots', 'stock_events', 'stock_movements', 'request_results'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->assertSame('0.000', $this->line->fresh()->received_qty);
        $this->assertSame(1, $this->plan->fresh()->version);
    }

    public function test_only_plan_read_permission_does_not_allow_reading_actual_receipts_and_create_alone_cannot_commit_unreadable_results(): void
    {
        $receipt = $this->receiptFixture();
        $this->authenticateApiDevice($this->actor(['purchase-plans.view']));
        $this->getJson('/api/v1/goods-receipts/'.$receipt->id)->assertForbidden();
        $this->getJson('/api/v1/goods-receipts?site_id='.$this->site->id)->assertForbidden();
        $this->authenticateApiDevice($this->actor(['goods-receipts.create']));
        $this->postJson('/api/v1/purchase-plans/'.$this->plan->id.'/receive', [...$this->input('1'), 'request_key' => 'unreadable-receipt'])->assertForbidden();
        $this->assertDatabaseCount('goods_receipts', 1);
        $this->assertDatabaseCount('lots', 0);
        $this->assertDatabaseCount('stock_events', 0);
        $this->assertDatabaseCount('request_results', 0);
        $this->assertSame('0.000', $this->line->fresh()->received_qty);
    }

    public function test_receipt_listing_applies_site_plan_shift_discrepancy_time_and_literal_search_filters_with_pagination(): void
    {
        $first = $this->receiptFixture(['code' => 'GR_100', 'received_at' => new DateTimeImmutable('2026-12-02T18:00:00Z'), 'has_discrepancy' => true]);
        $second = $this->receiptFixture(['code' => 'GRX100', 'received_at' => new DateTimeImmutable('2026-12-02T19:00:00Z')]);
        $this->authenticateApiDevice($this->actor(['goods-receipts.view']));
        $base = ['site_id' => $this->site->id];
        $this->getJson('/api/v1/goods-receipts?'.http_build_query([...$base, 'per_page' => 1]))->assertOk()
            ->assertJsonPath('pagination.total', 2)->assertJsonPath('pagination.last_page', 2)->assertJsonPath('data.0.id', $second->id);
        $this->getJson('/api/v1/goods-receipts?'.http_build_query([...$base, 'plan_id' => $this->plan->id, 'shift_id' => $this->shift->id,
            'has_discrepancy' => '1', 'from_at' => '2026-12-03T01:00:00+07:00', 'to_at' => '2026-12-03T01:00:00+07:00']))
            ->assertOk()->assertJsonPath('pagination.total', 1)->assertJsonPath('data.0.id', $first->id);
        $this->getJson('/api/v1/goods-receipts?'.http_build_query([...$base, 'search' => 'GR_100']))->assertOk()->assertJsonPath('pagination.total', 1);
        $this->getJson('/api/v1/goods-receipts?'.http_build_query([...$base, 'has_discrepancy' => '0']))->assertOk()->assertJsonPath('data.0.id', $second->id);
        foreach ([[], [...$base, 'sort' => 'site_id'], [...$base, 'per_page' => 101], [...$base, 'from_at' => '2026-02-30T00:00:00Z'],
            [...$base, 'from_at' => '2026-12-03T00:00:00Z', 'to_at' => '2026-12-02T00:00:00Z']] as $filters) {
            $this->getJson('/api/v1/goods-receipts?'.http_build_query($filters))->assertUnprocessable();
        }
    }

    /** @param list<string> $permissions
     * @param  list<Site>|null  $sites
     */
    private function actor(array $permissions, ?array $sites = null): User
    {
        $role = Role::query()->create(['code' => 'receipt-api-'.Str::uuid(), 'name' => 'Vai trò API phiếu nhận', 'version' => 1]);
        $role->permissions()->sync(Permission::whereIn('code', $permissions)->pluck('id'));
        $user = User::factory()->create();
        $user->roles()->attach($role);
        $user->sites()->attach(array_map(fn (Site $site) => $site->id, $sites ?? [$this->site]));

        return $user;
    }

    /** @return array<string, mixed> */
    private function input(string $qty): array
    {
        return ['site_id' => $this->site->id, 'expected_shift_id' => $this->shift->id, 'version' => 1,
            'lines' => [['purchase_plan_line_id' => $this->line->id, 'accepted_qty' => $qty]]];
    }

    /** @param array<string, mixed> $overrides */
    private function receiptFixture(array $overrides = []): GoodsReceipt
    {
        return GoodsReceipt::factory()->create(['purchase_plan_id' => $this->plan->id, 'site_id' => $this->site->id,
            'shift_id' => $this->shift->id, 'business_period_id' => $this->shift->business_period_id, ...$overrides]);
    }
}
