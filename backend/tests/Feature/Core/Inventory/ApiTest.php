<?php

namespace Tests\Feature\Core\Inventory;

use App\Models\Lot;
use App\Models\OpeningBalance;
use App\Models\Product;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\StockEvent;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Modules\Inventory\Actions\PostOpeningBalance;
use App\Modules\Inventory\Actions\SaveOpeningBalance;
use App\Support\Clock\Clock;
use Database\Seeders\PermissionSeeder;
use DateTimeImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Tests\Support\AuthenticatesApiDevice;
use Tests\Unit\Shared\FrozenClock;

class ApiTest extends InventoryPostingTestCase
{
    use AuthenticatesApiDevice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-02T10:00:00.123456Z')));
    }

    public function test_save_update_read_and_post_are_separate_idempotent_api_commands(): void
    {
        $site = Site::factory()->create();
        $actor = $this->manager([$site]);
        $data = $this->input($site);
        $this->authenticateApiDevice($actor);
        $first = $this->postJson('/api/v1/opening-balances', $data, ['Idempotency-Key' => 'api-draft'])->assertOk()->assertJsonPath('status', 'DRAFT')->json();
        $id = $first['document_id'];
        $this->postJson('/api/v1/opening-balances', [...$data, 'request_key' => 'api-draft'])->assertOk()->assertJsonPath('document_id', $id);
        $this->assertSame(0, StockEvent::count());
        $this->getJson('/api/v1/opening-balances/'.$id)->assertOk()->assertJsonPath('data.lines.0.fifo_date_estimated', true)->assertJsonPath('data.lines.0.qty', '2.500');
        $update = [...$data, 'version' => 1, 'notes' => 'Đã đối chiếu'];
        $this->putJson('/api/v1/opening-balances/'.$id, $update, ['Idempotency-Key' => 'api-update'])->assertOk()->assertJsonPath('version', 2);
        $this->postJson('/api/v1/opening-balances/'.$id.'/post', ['version' => 2], ['Idempotency-Key' => 'api-post'])->assertOk()->assertJsonPath('status', 'POSTED')->assertJsonPath('site_id', $site->id);
        $this->postJson('/api/v1/opening-balances/'.$id.'/post', ['version' => 2, 'request_key' => 'api-post'])->assertOk();
        $this->assertSame(1, StockEvent::count());
        $this->assertSame(1, StockMovement::count());
        $this->assertSame('READY_TO_OPERATE', $site->fresh()->opening_status);
    }

    public function test_zero_opening_requires_explicit_count_confirmation_and_has_no_zero_movements(): void
    {
        $site = Site::factory()->create();
        $actor = $this->manager([$site]);
        $this->authenticateApiDevice($actor);
        $data = $this->input($site, ['lines' => [], 'counted_total_qty' => '0.000', 'count_confirmed' => false]);
        $id = $this->postJson('/api/v1/opening-balances', [...$data, 'request_key' => 'zero-save'])->assertOk()->json('document_id');
        $this->postJson('/api/v1/opening-balances/'.$id.'/post', ['request_key' => 'zero-unconfirmed', 'version' => 1])->assertConflict();
        $this->putJson('/api/v1/opening-balances/'.$id, [...$data, 'request_key' => 'zero-confirm', 'version' => 1, 'count_confirmed' => true])->assertOk();
        $this->postJson('/api/v1/opening-balances/'.$id.'/post', ['request_key' => 'zero-post', 'version' => 2])->assertOk()->assertJsonPath('total_qty', '0.000');
        $this->assertSame(1, StockEvent::count());
        $this->assertSame(0, StockMovement::count());
        $this->assertSame(0, StockBalance::count());
    }

    public function test_drafts_are_private_to_opening_management_but_posted_documents_allow_site_stock_readers(): void
    {
        $site = Site::factory()->create();
        $other = Site::factory()->create();
        $manager = $this->manager([$site]);
        $draft = $this->draft($manager, $site);
        $reader = $this->postingActor([$site], ['stock.view']);
        $this->authenticateApiDevice($reader);
        $this->getJson('/api/v1/opening-balances')->assertOk()->assertJsonPath('pagination.total', 0);
        $this->getJson('/api/v1/opening-balances/'.$draft->id)->assertForbidden();
        app(PostOpeningBalance::class)->handle($manager, 'post-source', ['opening_balance_id' => $draft->id, 'version' => 1]);
        $this->getJson('/api/v1/opening-balances/'.$draft->id)->assertOk()->assertJsonPath('data.status', 'POSTED');
        $this->getJson('/api/v1/opening-balances')->assertOk()->assertJsonPath('pagination.total', 1);
        $this->getJson('/api/v1/opening-balances?site_id='.$other->id)->assertForbidden();
        $this->getJson('/api/v1/inventory/balances?site_id='.$other->id)->assertForbidden();
        $this->putJson('/api/v1/opening-balances/'.$draft->id, [...$this->input($site), 'version' => 2, 'request_key' => 'reader-write'])->assertForbidden();
    }

    public function test_costs_and_supplier_fields_are_whitelisted_per_site_on_every_detail_projection(): void
    {
        $site = Site::factory()->create();
        $manager = $this->manager([$site]);
        $supplier = Supplier::factory()->create(['name' => 'Nhà cung cấp bí mật']);
        $data = $this->input($site);
        $data['lines'][0] += ['supplier_id' => $supplier->id, 'unit_cost' => '12345.6789', 'cost_due_date' => '2026-12-05'];
        $draft = $this->draft($manager, $site, $data);
        $blindManager = $this->postingActor([$site], ['opening-balances.manage']);
        $this->authenticateApiDevice($blindManager);
        $body = $this->getJson('/api/v1/opening-balances/'.$draft->id)->assertOk()->assertJsonPath('data.permissions.edit', false)->json('data');
        $this->assertArrayNotHasKey('unit_cost', $body['lines'][0]);
        $this->assertArrayNotHasKey('supplier_id', $body['lines'][0]);
        app(PostOpeningBalance::class)->handle($manager, 'post-priced', ['opening_balance_id' => $draft->id, 'version' => 1]);
        $reader = $this->postingActor([$site], ['stock.view']);
        $this->authenticateApiDevice($reader);
        $lot = Lot::query()->sole();
        foreach (['/inventory/balances?site_id='.$site->id, '/inventory/movements?site_id='.$site->id, '/lots/'.$lot->id.'?site_id='.$site->id] as $path) {
            $response = $this->getJson('/api/v1'.$path)->assertOk();
            $this->assertStringNotContainsString('unit_cost', $response->getContent());
            $this->assertStringNotContainsString('current_cost', $response->getContent());
            $this->assertStringNotContainsString($supplier->id, $response->getContent());
        }
        $this->authenticateApiDevice($manager);
        $this->getJson('/api/v1/lots/'.$lot->id.'?site_id='.$site->id)->assertOk()->assertJsonPath('data.lot.unit_cost', '12345.6789')->assertJsonPath('data.lot.supplier.id', $supplier->id);
    }

    public function test_market_permission_only_returns_product_and_site_quantities_without_lot_or_source_access(): void
    {
        $site = Site::factory()->create();
        $other = Site::factory()->create();
        $manager = $this->manager([$site, $other]);
        $draft = $this->draft($manager, $site);
        app(PostOpeningBalance::class)->handle($manager, 'market-post', ['opening_balance_id' => $draft->id, 'version' => 1]);
        $lot = Lot::query()->sole();
        $market = $this->postingActor([], ['stock.market.view']);
        $this->authenticateApiDevice($market);
        $response = $this->getJson('/api/v1/inventory/market')->assertOk()->assertJsonPath('data.0.sites.0.sellable_qty', '2.500');
        $row = $response->json('data.0');
        $this->assertEqualsCanonicalizing(['product', 'sites', 'transit', 'system_stock_qty'], array_keys($row));
        $this->assertSame('2.500', $row['system_stock_qty']);
        $this->assertSame(['sellable_qty' => '0.000', 'hold_qty' => '0.000', 'updated_at' => null], $row['transit']);
        $this->assertEqualsCanonicalizing(['id', 'code', 'name'], array_keys($row['product']));
        $this->assertEqualsCanonicalizing(['site_id', 'sellable_qty', 'hold_qty', 'updated_at'], array_keys($row['sites'][0]));
        $this->assertStringNotContainsString($lot->id, $response->getContent());
        $this->assertStringNotContainsString($draft->id, $response->getContent());
        $this->getJson('/api/v1/inventory/balances?site_id='.$site->id)->assertForbidden();
        $this->getJson('/api/v1/lots/'.$lot->id.'?site_id='.$site->id)->assertForbidden();
        $this->getJson('/api/v1/inventory/market?site_id='.$site->id)->assertUnprocessable();
    }

    public function test_as_of_uses_utc_event_posted_time_not_opening_date_or_todays_balance(): void
    {
        $site = Site::factory()->create();
        $manager = $this->manager([$site]);
        $draft = $this->draft($manager, $site);
        app(PostOpeningBalance::class)->handle($manager, 'historical-post', ['opening_balance_id' => $draft->id, 'version' => 1]);
        StockBalance::query()->update(['qty' => '99.000']); // Deliberately divergent current fixture proves history uses ledger.
        $this->authenticateApiDevice($manager);
        $before = http_build_query(['site_id' => $site->id, 'as_of' => '2026-12-02T16:59:59+07:00']);
        $at = http_build_query(['site_id' => $site->id, 'as_of' => '2026-12-02T17:00:00.123456+07:00']);
        $this->getJson('/api/v1/inventory/balances?'.$before)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/inventory/balances?'.$at)->assertOk()->assertJsonPath('data.0.qty', '2.500')->assertJsonPath('as_of', '2026-12-02T10:00:00.123456Z');
        $this->getJson('/api/v1/inventory/availability?'.$at)->assertOk()->assertJsonPath('data.0.sellable_qty', '2.500');
        $this->getJson('/api/v1/inventory/balances?site_id='.$site->id)->assertOk()->assertJsonPath('data.0.qty', '99.000');
        $this->getJson('/api/v1/inventory/market?'.http_build_query(['as_of' => '2026-12-02T10:00:00.123456Z']))->assertOk()->assertJsonPath('data.0.sites.0.sellable_qty', '2.500');
    }

    public function test_report_rows_and_count_share_snapshot_when_current_balance_changes_between_queries(): void
    {
        $site = Site::factory()->create();
        $manager = $this->manager([$site]);
        $draft = $this->draft($manager, $site);
        app(PostOpeningBalance::class)->handle($manager, 'snapshot-post', ['opening_balance_id' => $draft->id, 'version' => 1]);
        $changed = false;
        DB::listen(function (QueryExecuted $event) use (&$changed): void {
            if (! $changed && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'select count(*)')) {
                $changed = true;
                StockBalance::query()->update(['qty' => '99.000']);
            }
        });
        $this->authenticateApiDevice($manager);
        $this->getJson('/api/v1/inventory/balances?site_id='.$site->id)->assertOk()->assertJsonPath('data.0.qty', '2.500');
        $this->assertTrue($changed);
        $this->assertSame('99.000', StockBalance::query()->sole()->qty);
        $this->getJson('/api/v1/inventory/balances?site_id='.$site->id)->assertOk()->assertJsonPath('data.0.qty', '99.000');
    }

    public function test_availability_preserves_large_decimal_strings_and_splits_hold_from_sellable(): void
    {
        $site = Site::factory()->create();
        $manager = $this->manager([$site]);
        $data = $this->input($site);
        $data['lines'][0]['qty'] = '900719925474099.123';
        $data['counted_total_qty'] = '900719925474099.125';
        $data['lines'][] = [...$data['lines'][0], 'condition' => 'HOLD', 'qty' => '0.002'];
        $draft = $this->draft($manager, $site, $data);
        app(PostOpeningBalance::class)->handle($manager, 'large-post', ['opening_balance_id' => $draft->id, 'version' => 1]);
        $this->authenticateApiDevice($manager);
        $this->getJson('/api/v1/inventory/availability?site_id='.$site->id)->assertOk()->assertJsonPath('data.0.sellable_qty', '900719925474099.123')->assertJsonPath('data.0.hold_qty', '0.002');
    }

    public function test_invalid_times_ranges_and_key_transport_return_422_and_device_revocation_returns_401(): void
    {
        $site = Site::factory()->create();
        $actor = $this->manager([$site]);
        $device = $this->authenticateApiDevice($actor);
        foreach (['2026-12-01', '2026-02-30T00:00:00Z', '2027-01-01T00:00:00Z'] as $asOf) {
            $this->getJson('/api/v1/inventory/balances?'.http_build_query(['site_id' => $site->id, 'as_of' => $asOf]))->assertUnprocessable();
        }
        $this->getJson('/api/v1/inventory/movements?'.http_build_query(['site_id' => $site->id, 'from_at' => '2026-12-02T09:00:00Z', 'to_at' => '2026-12-01T09:00:00Z']))->assertUnprocessable();
        $this->getJson('/api/v1/inventory/balances?site_id='.$site->id.'&per_page=101')->assertUnprocessable();
        $data = $this->input($site);
        $this->postJson('/api/v1/opening-balances?request_key=query', $data)->assertUnprocessable();
        $this->postJson('/api/v1/opening-balances', [...$data, 'request_key' => 'body'], ['Idempotency-Key' => 'header'])->assertUnprocessable();
        $device->update(['revoked_at' => now()]);
        $this->getJson('/api/v1/inventory/balances?site_id='.$site->id)->assertUnauthorized();
    }

    public function test_shared_draft_never_reveals_metadata_from_an_unassigned_origin_even_with_destination_cost_permission(): void
    {
        $origin = Site::factory()->create();
        $destination = Site::factory()->create();
        $manager = $this->manager([$origin, $destination]);
        $data = $this->input($origin);
        $data['lines'][0]['unit_cost'] = '76543.2100';
        $data['lines'][0]['cost_due_date'] = '2026-12-05';
        $source = $this->draft($manager, $origin, $data);
        app(PostOpeningBalance::class)->handle($manager, 'post-origin', ['opening_balance_id' => $source->id, 'version' => 1]);
        $lot = Lot::query()->sole();
        $actor = $this->postingActor([$destination], ['opening-balances.manage', 'stock.view', 'costs.view']);
        $draft = app(SaveOpeningBalance::class)->handle($actor, 'shared-unassigned', ['site_id' => $destination->id, 'code' => 'TD-SHARED', 'opening_at' => '2026-12-02T09:00:00Z', 'lines' => [['lot_id' => $lot->id, 'condition' => 'SELLABLE', 'qty' => '1.000']], 'counted_total_qty' => '1.000', 'count_confirmed' => true]);
        $this->authenticateApiDevice($actor);
        $response = $this->getJson('/api/v1/opening-balances/'.$draft['document_id'])->assertOk();
        $this->assertArrayNotHasKey('lot', $response->json('data.lines.0'));
        $this->assertStringNotContainsString('76543.2100', $response->getContent());
        $this->assertStringNotContainsString('2026-12-05', $response->getContent());
        $this->getJson('/api/v1/lots/'.$lot->id.'?site_id='.$destination->id)->assertForbidden();
        $this->getJson('/api/v1/lots/'.$lot->id.'?site_id='.$origin->id)->assertForbidden();
    }

    private function manager(array $sites): User
    {
        return $this->postingActor($sites, ['opening-balances.manage', 'stock.view', 'costs.view', 'costs.manage', 'suppliers.view', 'stock.market.view']);
    }

    private function input(Site $site, array $overrides = []): array
    {
        return [...['site_id' => $site->id, 'code' => 'TD-API', 'opening_at' => '2026-12-01T16:00:00Z', 'lines' => [['lot_code' => 'LOT-API', 'product_id' => Product::factory()->create()->id, 'condition' => 'SELLABLE', 'qty' => '2.500', 'fifo_estimation_reason' => 'Đối chiếu sổ cũ']], 'counted_total_qty' => '2.500', 'count_confirmed' => true, 'notes' => null], ...$overrides];
    }

    private function draft(User $actor, Site $site, ?array $data = null): OpeningBalance
    {
        $result = app(SaveOpeningBalance::class)->handle($actor, 'create-source', $data ?? $this->input($site));

        return OpeningBalance::query()->findOrFail($result['document_id']);
    }
}
