<?php

declare(strict_types=1);

namespace Tests\Feature\Core\Office;

use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Modules\Inventory\Actions\PostAdminStockAdjustment;
use App\Modules\Inventory\Actions\PostOpeningBalance;
use App\Modules\Inventory\Actions\SaveOpeningBalance;
use App\Modules\Purchasing\Actions\PostAdminDirectReceipt;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Core\SaleReturns\SaleReturnTestCase;

/** Public native operations build stock fixtures; ST008 itself only reads and exports. */
final class InventoryStockPageTest extends SaleReturnTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->withoutVite();
        $this->site->update(['code' => 'INV-A', 'name' => 'Sạp A tồn kho']);
        $this->product->update(['code' => 'INV-01', 'name' => 'Bắp cải']);
    }

    public function test_native_site_product_grains_positive_distinct_lots_and_fifo_detail_preserve_quantity_and_latest_movement_meaning(): void
    {
        $fixture = $this->nativeFixture();
        $this->actingAs($this->actor, 'web');
        $before = $this->businessState();
        $data = $this->data();
        $this->assertSame('CURRENT_SITE_STOCK', $data['basis']);
        $this->assertSame(['55.000', '52.000', '3.000', 5, 2], $this->totals($data));
        $this->assertSame(2, $data['stocks']['pagination']['total']);
        $this->assertSame(4, $data['stocks']['pagination']['per_page']);
        $this->assertSame([$this->product->id, $this->product->id], array_column(array_column($data['stocks']['rows'], 'product'), 'id'));
        $this->assertSame([$this->site->id, $fixture['site_b']->id], array_column(array_column($data['stocks']['rows'], 'site'), 'id'));
        $this->assertSame([4, 1], array_column($data['stocks']['rows'], 'lot_count'));
        $this->assertSame($this->site->id, $data['detail']['site']['id']);
        $this->assertSame(5, $data['detail']['total']); // Four physical lots; one has both conditions.
        $this->assertCount(5, $data['detail']['rows']);
        $this->assertSame(4, count(array_unique(array_column(array_column($data['detail']['rows'], 'lot'), 'id'))));
        $receiptTies = [$fixture['a_sell_lot'], $fixture['a_hold_lot']];
        sort($receiptTies, SORT_STRING);
        $this->assertSame([$this->lots[0]->id, $this->lots[0]->id, $this->lots[1]->id, ...$receiptTies], array_column(array_column($data['detail']['rows'], 'lot'), 'id'));
        $tieRows = array_values(array_filter($data['detail']['rows'], fn ($row) => in_array($row['lot']['id'], $receiptTies, true)));
        $this->assertSame($tieRows[0]['lot']['fifo_at'], $tieRows[1]['lot']['fifo_at']);
        $firstLot = array_values(array_filter($data['detail']['rows'], fn ($row) => $row['lot']['id'] === $this->lots[0]->id));
        $this->assertCount(2, $firstLot);
        $sell = array_values(array_filter($firstLot, fn ($row) => $row['condition'] === 'SELLABLE'))[0];
        $this->assertSame('7.000', $sell['qty']);
        $this->assertSame('3.000', $sell['latest_movement']['qty_delta']); // Latest delta is not the balance.
        $this->assertNotSame($sell['qty'], $sell['latest_movement']['qty_delta']);
        $this->assertNotSame($sell['latest_movement']['type'], $sell['latest_movement']['label']);
        $movement = StockMovement::query()->findOrFail($sell['latest_movement']['id']);
        $this->assertSame([$movement->event_id, $movement->qty_delta], [$sell['latest_movement']['event_id'], $sell['latest_movement']['qty_delta']]);
        $this->assertSame($this->lots[0]->id, $data['detail']['rows'][0]['lot']['id']);
        $this->assertTrue($data['stocks']['rows'][0]['permissions']['adjust']);
        $atA = $this->data(['site_id' => $this->site->id]);
        $this->assertSame(['45.000', '42.000', '3.000', 4, 2], $this->totals($atA));
        $zero = $this->data(['product_id' => $fixture['zero_product']->id]);
        $this->assertSame(['0.000', '0.000', '0.000', 0, 0], $this->totals($zero));
        $this->assertSame([], $zero['stocks']['rows']);
        $this->assertNull($zero['detail']);
        foreach (['unit_cost', 'supplier_id', '_export_rows', '_access_scope', 'current_manifest', 'request_key'] as $private) {
            $this->assertStringNotContainsString('"'.$private.'"', json_encode($data, JSON_THROW_ON_ERROR));
        }
        $this->assertSame($before, $this->businessState());
    }

    public function test_filters_lookups_and_four_row_selection_use_authorized_balance_membership_and_literal_search(): void
    {
        $fixture = $this->nativeFixture();
        $this->moreProducts(22);
        $onlyB = Product::factory()->create(['code' => 'INV-B-ONLY', 'name' => 'Chỉ có tại sạp B']);
        $this->receipt($fixture['site_b'], [['product_id' => $onlyB->id, 'accepted_qty' => '3']], 'only-b');
        $this->actingAs($this->actor, 'web');
        $first = $this->data();
        $second = $this->data(['page' => 2]);
        $this->assertCount(4, $first['stocks']['rows']);
        $this->assertCount(4, $second['stocks']['rows']);
        $this->assertSame($first['summary'], $second['summary']);
        $this->assertSame($first['source_fingerprint'], $second['source_fingerprint']);
        $offPage = $second['stocks']['rows'][0];
        $query = ['detail_product_id' => $offPage['product']['id'], 'detail_site_id' => $offPage['site']['id']];
        $this->getJson($this->url($query))->assertNotFound();
        $selected = $this->data([...$query, 'page' => 2]);
        $this->assertSame($offPage['product']['id'], $selected['detail']['product']['id']);
        $this->assertSame($second['source_fingerprint'], $selected['source_fingerprint']);
        $this->getJson($this->url([...$query, 'product_id' => $this->product->id]))->assertNotFound();
        $emptyPair = $this->data(['product_id' => $onlyB->id, 'site_id' => $this->site->id]);
        $this->assertSame([], $emptyPair['stocks']['rows']);
        $this->assertSame(['0.000', '0.000', '0.000', 0, 0], $this->totals($emptyPair));
        $clamped = $this->data(['page' => 999]);
        $this->assertSame($clamped['stocks']['pagination']['last_page'], $clamped['stocks']['pagination']['page']);
        $unknown = Product::factory()->create();
        $this->getJson($this->url(['product_id' => $unknown->id]))->assertNotFound();
        foreach ([['detail_product_id' => $this->product->id], ['detail_site_id' => $this->site->id], ['page' => 0],
            ['page' => '1.5'], ['product_id' => 'bad'], ['condition' => 'HOLD'], ['as_of' => '2026-12-01'], ['search' => 'x']] as $invalid) {
            $this->getJson($this->url($invalid))->assertUnprocessable();
        }
        $lookup = '/crm/inventory/stitch-products?';
        $options = $this->getJson($lookup.'per_page=20')->assertOk()->assertJsonCount(20, 'data')->json();
        $this->assertGreaterThan(1, $options['pagination']['last_page']);
        foreach (['100%' => '100% Cải', 'Cải_' => 'Cải_đỏ'] as $needle => $label) {
            $found = $this->getJson($lookup.http_build_query(['search' => $needle, 'per_page' => 20]))->assertOk()->json('data');
            $this->assertCount(1, $found);
            $this->assertStringContainsString($label, $found[0]['label']);
        }
        $this->getJson($lookup.'per_page=21')->assertUnprocessable();
        $this->getJson('/crm/inventory/stitch-sites?per_page=20')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/crm/inventory/stitch-sites?'.http_build_query(['search' => $this->site->name, 'per_page' => 20]))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->site->id);
        $this->getJson('/crm/inventory/stitch-sites?per_page=21')->assertUnprocessable();
    }

    public function test_page_and_details_need_current_stock_scope_but_historical_inactive_sites_remain_readable_without_catalog_or_cost_grants(): void
    {
        $fixture = $this->nativeFixture();
        $this->get('/crm/inventory')->assertRedirect('/login');
        $this->getJson($this->url())->assertUnauthorized();
        foreach ([['catalog.manage'], ['inventory.adjust']] as $permissions) {
            $this->actingAs($this->reader($permissions), 'web')->getJson($this->url())->assertForbidden();
        }
        $this->actingAs($this->reader(['stock.view'], []), 'web')->getJson($this->url())->assertForbidden();
        $reader = $this->reader(['stock.view']);
        $this->actingAs($reader, 'web');
        $data = $this->data();
        $this->assertSame('45.000', $data['summary']['qty']);
        $this->assertFalse($data['capabilities']['adjust']);
        $this->assertFalse($data['stocks']['rows'][0]['permissions']['adjust']);
        $this->assertFalse($data['detail']['permissions']['adjust']);
        $this->assertStringNotContainsString($fixture['site_b']->name, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        $this->getJson($this->url(['site_id' => $fixture['site_b']->id]))->assertNotFound();
        $this->getJson('/crm/inventory/stitch-sites?'.http_build_query(['search' => $fixture['site_b']->code, 'per_page' => 20]))->assertOk()->assertJsonCount(0, 'data');
        $fixture['site_b']->update(['is_active' => false]);
        $this->actingAs($this->reader(['stock.view'], [$fixture['site_b']]), 'web');
        $inactive = $this->data();
        $this->assertSame('10.000', $inactive['summary']['qty']);
        $this->assertSame($fixture['site_b']->id, $inactive['stocks']['rows'][0]['site']['id']);
        $this->getJson('/crm/inventory/stitch-sites?per_page=20')->assertOk()->assertJsonPath('data.0.id', $fixture['site_b']->id);
        $this->actingAs($this->actor, 'web')->get('/crm/inventory?condition=HOLD')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Crm/InventoryStock', false)->has('initialAttention')->etc());
    }

    public function test_snapshot_keeps_rows_details_summary_and_fingerprint_coherent_and_final_scope_identity_revocations_fail_closed(): void
    {
        $this->nativeFixture();
        $changed = false;
        DB::listen(function (QueryExecuted $event) use (&$changed): void {
            if (! $changed && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `stock_balances`')) {
                $changed = true;
                $this->receipt($this->site, [['product_id' => $this->product->id, 'accepted_qty' => '1.125']], 'snapshot-receipt');
            }
        });
        $this->actingAs($this->actor, 'web');
        $before = $this->data(['site_id' => $this->site->id]);
        $this->assertTrue($changed);
        $this->assertSame('45.000', $before['summary']['qty']);
        $this->assertSame('45.000', $before['stocks']['rows'][0]['qty']);
        $this->assertSame(5, $before['detail']['total']);
        $after = $this->data(['site_id' => $this->site->id]);
        $this->assertSame('46.125', $after['summary']['qty']);
        $this->assertSame(6, $after['detail']['total']);
        $this->assertNotSame($before['source_fingerprint'], $after['source_fingerprint']);
        $reader = $this->reader(['stock.view']);
        $role = $reader->roles()->sole();
        $revoked = false;
        DB::listen(function (QueryExecuted $event) use ($role, &$revoked): void {
            if (! $revoked && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `stock_balances`')) {
                $revoked = true;
                $role->permissions()->detach();
            }
        });
        $this->actingAs($reader, 'web')->getJson($this->url())->assertForbidden();
        $this->assertTrue($revoked);
        $this->actingAs($this->reader(['stock.view']), 'web');
        $assigned = auth()->user();
        $detached = false;
        DB::listen(function (QueryExecuted $event) use ($assigned, &$detached): void {
            if (! $detached && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `stock_balances`')) {
                $detached = true;
                $assigned->sites()->detach();
            }
        });
        $this->getJson($this->url())->assertForbidden();
        $this->assertTrue($detached);
        $disabled = false;
        DB::listen(function (QueryExecuted $event) use (&$disabled): void {
            if (! $disabled && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `stock_balances`')) {
                $disabled = true;
                DB::table('users')->where('id', $this->actor->id)->update(['is_active' => false]);
            }
        });
        $this->actingAs($this->actor, 'web')->getJson($this->url())->assertForbidden();
        $this->assertTrue($disabled);
    }

    public function test_cache_ledger_drift_missing_positive_cache_and_false_positive_zero_cache_return_source_conflict_only_inside_scope(): void
    {
        $fixture = $this->nativeFixture();
        $this->actingAs($this->actor, 'web');
        $balance = StockBalance::query()->where('lot_id', $this->lots[0]->id)->where('condition', 'SELLABLE')->sole();
        DB::table('stock_balances')->where('id', $balance->id)->update(['qty' => '7.001']);
        $this->getJson($this->url())->assertConflict()->assertJsonPath('code', 'INVENTORY_STOCK_SOURCE_INCONSISTENT');
        DB::table('stock_balances')->where('id', $balance->id)->update(['qty' => '7.000']);
        $original = (array) DB::table('stock_balances')->where('id', $balance->id)->sole();
        DB::table('stock_balances')->where('id', $balance->id)->delete();
        $this->getJson($this->url())->assertConflict()->assertJsonPath('code', 'INVENTORY_STOCK_SOURCE_INCONSISTENT');
        DB::table('stock_balances')->insert($original);
        $zero = StockBalance::query()->where('lot_id', $fixture['zero_lot'])->sole();
        $this->assertSame('0.000', $zero->qty);
        DB::table('stock_balances')->where('id', $zero->id)->update(['qty' => '0.001']);
        $this->getJson($this->url())->assertConflict()->assertJsonPath('code', 'INVENTORY_STOCK_SOURCE_INCONSISTENT');
        DB::table('stock_balances')->where('id', $zero->id)->update(['qty' => '0.000']);
        $private = StockBalance::query()->where('lot_id', $fixture['b_lot'])->sole();
        DB::table('stock_balances')->where('id', $private->id)->update(['qty' => '10.001']);
        $this->actingAs($this->reader(['stock.view']), 'web');
        $this->assertSame('45.000', $this->data()['summary']['qty']);
        $this->actingAs($this->actor, 'web')->getJson($this->url())->assertConflict()->assertJsonPath('code', 'INVENTORY_STOCK_SOURCE_INCONSISTENT');
        DB::table('stock_balances')->where('id', $private->id)->update(['qty' => '10.000']);
        $this->assertSame('55.000', $this->data()['summary']['qty']);
    }

    public function test_csv_uses_all_filtered_groups_from_page_two_with_hmac_snapshot_safe_cells_and_live_permission_stale_rejection(): void
    {
        $this->nativeFixture();
        $this->moreProducts(5);
        $this->site->update(['name' => '+SUM(1,2)']);
        $this->actingAs($this->actor, 'web');
        $first = $this->data();
        $page = $this->data(['page' => 2]);
        $this->assertSame(7, $page['stocks']['pagination']['total']);
        $this->assertCount(3, $page['stocks']['rows']);
        $this->assertSame($first['summary'], $page['summary']);
        $this->assertSame($first['source_fingerprint'], $page['source_fingerprint']);
        $this->assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', $page['source_fingerprint']);
        $secret = config('app.key');
        $this->assertIsString($secret);
        $this->assertNotEmpty($secret);
        $this->assertStringNotContainsString($secret, json_encode($page, JSON_THROW_ON_ERROR));
        try {
            config(['app.key' => 'base64:'.base64_encode(str_repeat('x', 32))]);
            $otherSecret = $this->data(['page' => 2]);
            $this->assertSame($page['summary'], $otherSecret['summary']);
            $this->assertNotSame($page['source_fingerprint'], $otherSecret['source_fingerprint']);
        } finally {
            config(['app.key' => $secret]);
        }
        $selected = $page['stocks']['rows'][0];
        $query = ['page' => 2, 'detail_product_id' => $selected['product']['id'], 'detail_site_id' => $selected['site']['id'],
            'expected_source_fingerprint' => $page['source_fingerprint']];
        $before = $this->businessState();
        $csv = $this->get('/crm/inventory/export?'.http_build_query($query))->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8')->getContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString("\r\n", $csv);
        $rows = $this->csvRows($csv);
        $this->assertCount(7, $rows);
        $this->assertContains("'=SUM(1,2)", array_column($rows, 1));
        $this->assertNotEmpty(array_filter(array_column($rows, 2), fn ($cell) => str_contains($cell, '+SUM(1,2)')));
        $filtered = $this->data(['product_id' => $this->product->id]);
        $filteredCsv = $this->get('/crm/inventory/export?'.http_build_query(['product_id' => $this->product->id, 'expected_source_fingerprint' => $filtered['source_fingerprint']]))->assertOk()->getContent();
        $this->assertCount(2, $this->csvRows($filteredCsv));
        foreach (['_export_rows', '_access_scope', 'payload_hash', 'request_key', $secret] as $private) {
            $this->assertStringNotContainsString($private, $csv);
        }
        $this->assertSame($before, $this->businessState());
        $this->getJson('/crm/inventory/export')->assertUnprocessable();
        $this->getJson('/crm/inventory/export?expected_source_fingerprint=bad')->assertUnprocessable();
        $selectedLot = $page['detail']['rows'][0]['lot']['id'];
        $selectedBalance = StockBalance::query()->where('lot_id', $selectedLot)->where('condition', 'SELLABLE')->sole();
        app(PostAdminStockAdjustment::class)->handle($this->actor, 'inventory-csv-remove-selected', ['site_id' => $this->site->id,
            'reason_text' => 'Đối chiếu chứng từ đã xuất hết mặt hàng được chọn', 'notes' => 'Chuẩn bị kiểm chứng CSV nguồn cũ, không phải thao tác UI.',
            'lines' => [['lot_id' => $selectedLot, 'condition' => 'SELLABLE', 'qty_delta' => '-1', 'expected_qty_before' => $selectedBalance->qty,
                'expected_balance_version' => $selectedBalance->version, 'source_basis' => 'Đối chiếu tồn tại sạp']]]);
        $this->getJson($this->url(array_diff_key($query, ['expected_source_fingerprint' => true])))->assertNotFound();
        $this->getJson('/crm/inventory/export?'.http_build_query($query))->assertConflict()->assertJsonPath('code', 'INVENTORY_STOCK_SOURCE_CHANGED');
        $reader = $this->reader(['stock.view']);
        $this->actingAs($reader, 'web');
        $scoped = $this->data();
        $reader->roles()->sole()->permissions()->detach();
        $this->getJson('/crm/inventory/export?'.http_build_query(['expected_source_fingerprint' => $scoped['source_fingerprint']]))->assertForbidden();
    }

    /** @return array{site_b:Site,b_lot:string,zero_product:Product,zero_lot:string,a_sell_lot:string,a_hold_lot:string} */
    private function nativeFixture(): array
    {
        $this->stock(['8', '30']);
        $aSell = $this->receipt($this->site, [['product_id' => $this->product->id, 'accepted_qty' => '5']], 'a-sell');
        $aHold = $this->receipt($this->site, [['product_id' => $this->product->id, 'accepted_qty' => '2', 'condition' => 'HOLD']], 'a-hold');
        $sale = Sale::query()->findOrFail($this->postSale($this->confirmed($this->input('4', '10000')), 'inventory-retail')['document_id']);
        $this->receive($sale, [['sale_item_id' => $sale->items()->orderBy('line_no')->firstOrFail()->id, 'qty' => '1', 'disposition' => 'HOLD']], 'inventory-return-hold');
        $balance = StockBalance::query()->where('lot_id', $this->lots[0]->id)->where('condition', 'SELLABLE')->sole();
        app(PostAdminStockAdjustment::class)->handle($this->actor, 'inventory-admin-adjust', ['site_id' => $this->site->id,
            'reason_text' => 'Đối chiếu tồn đầu có chứng từ', 'notes' => 'Điều chỉnh trong sạp, không phải điều chuyển.',
            'lines' => [['lot_id' => $this->lots[0]->id, 'condition' => 'SELLABLE', 'qty_delta' => '3',
                'expected_qty_before' => $balance->qty, 'expected_balance_version' => $balance->version, 'source_basis' => 'Đếm và đối chiếu chứng từ gốc']]]);
        $zeroProduct = Product::factory()->create(['code' => 'INV-ZERO', 'name' => 'Hết hàng sau bán']);
        $zeroReceipt = $this->receipt($this->site, [['product_id' => $zeroProduct->id, 'accepted_qty' => '1']], 'a-zero');
        $input = $this->input('1', '10000');
        $input['groups'] = [['product_id' => $zeroProduct->id, 'total_qty' => '1', 'unit_price' => '10000']];
        $this->postSale($this->confirmed($input), 'inventory-deplete-zero');
        $b = Site::factory()->create(['code' => 'INV-B', 'name' => 'Sạp B tồn kho']);
        $this->actor->sites()->attach($b);
        $opening = app(SaveOpeningBalance::class)->handle($this->actor, 'inventory-b-opening', ['site_id' => $b->id, 'code' => 'INV-B-OPEN',
            'opening_at' => '2026-12-01T16:00:00Z', 'count_confirmed' => true, 'counted_total_qty' => '0', 'lines' => []]);
        app(PostOpeningBalance::class)->handle($this->actor, 'inventory-b-opening-post', ['opening_balance_id' => $opening['document_id'], 'version' => 1]);
        $bReceipt = $this->receipt($b, [['product_id' => $this->product->id, 'accepted_qty' => '10']], 'b-sell');

        return ['site_b' => $b, 'b_lot' => $bReceipt['lot_ids'][0], 'zero_product' => $zeroProduct, 'zero_lot' => $zeroReceipt['lot_ids'][0],
            'a_sell_lot' => $aSell['lot_ids'][0], 'a_hold_lot' => $aHold['lot_ids'][0]];
    }

    /** @param list<array<string,mixed>> $lines @return array<string,mixed> */
    private function receipt(Site $site, array $lines, string $key): array
    {
        $supplier = Supplier::query()->first() ?? Supplier::factory()->create();

        return app(PostAdminDirectReceipt::class)->handle($this->actor, 'inventory-'.$key, ['site_id' => $site->id,
            'supplier_id' => $supplier->id, 'delivery_ref' => strtoupper('INV-'.$key), 'lines' => $lines]);
    }

    private function moreProducts(int $count): void
    {
        $lines = [];
        foreach (range(1, $count) as $number) {
            $name = match ($number) {
                1 => '100% Cải', 2 => 'Cải_đỏ', 3 => 'CảiXđỏ', 5 => '=SUM(1,2)', default => 'Mặt hàng '.$number
            };
            $product = Product::factory()->create(['code' => 'INV-'.str_pad((string) ($number + 1), 2, '0', STR_PAD_LEFT), 'name' => $name]);
            $lines[] = ['product_id' => $product->id, 'accepted_qty' => '1'];
        }
        $this->receipt($this->site, $lines, 'many-products');
    }

    /** @param list<string> $permissions @param list<Site>|null $sites */
    private function reader(array $permissions, ?array $sites = null): User
    {
        $role = Role::factory()->create();
        $role->permissions()->sync(Permission::query()->whereIn('code', $permissions)->pluck('id'));
        $reader = User::factory()->create();
        $reader->roles()->attach($role);
        $reader->sites()->attach(array_map(fn (Site $site) => $site->id, $sites ?? [$this->site]));

        return $reader;
    }

    private function url(array $filters = []): string
    {
        return '/crm/inventory/stitch-data?'.http_build_query($filters);
    }

    private function data(array $filters = []): array
    {
        return $this->getJson($this->url($filters))->assertOk()->json();
    }

    private function totals(array $data): array
    {
        return array_map(fn ($key) => $data['summary'][$key], ['qty', 'sellable_qty', 'hold_qty', 'lot_count', 'hold_lot_count']);
    }

    private function businessState(): array
    {
        $state = [];
        foreach (['stock_balances', 'stock_movements', 'stock_events', 'lots', 'sales', 'sale_items', 'sale_returns',
            'sale_return_lines', 'goods_receipts', 'goods_receipt_lines', 'opening_balances', 'admin_stock_adjustments', 'admin_stock_adjustment_lines', 'request_results', 'audit_logs'] as $table) {
            $rows = DB::table($table)->orderBy('id')->get()->map(fn ($row) => json_encode((array) $row, JSON_THROW_ON_ERROR))->all();
            $state[$table] = hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR));
        }

        return $state;
    }

    private function csvRows(string $csv): array
    {
        $rows = array_map(fn ($line) => str_getcsv($line, ',', '"', ''), explode("\r\n", substr($csv, 3)));
        $index = array_search('Mã sản phẩm', array_column($rows, 0), true);
        $this->assertIsInt($index);
        $this->assertSame(['Mã sản phẩm', 'Sản phẩm', 'Sạp', 'Số lô tồn', 'SELLABLE (kg)', 'HOLD (kg)', 'Tổng tồn tại sạp (kg)'], $rows[$index]);

        return array_values(array_filter(array_slice($rows, $index + 1), fn ($row) => count($row) === 7));
    }
}
