<?php

declare(strict_types=1);

namespace Tests\Feature\Core\Office;

use App\Models\Permission;
use App\Models\Product;
use App\Models\PurchasePlan;
use App\Models\Reason;
use App\Models\RequestResult;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\Supplier;
use App\Models\User;
use App\Modules\Catalog\CatalogKind;
use App\Modules\Catalog\SaveCatalogEntry;
use App\Modules\Catalog\StoreProductImage;
use App\Modules\Inventory\Actions\PostAdminStockAdjustment;
use App\Modules\Inventory\Actions\PostWaste;
use App\Modules\Purchasing\Actions\PostAdminDirectReceipt;
use App\Modules\Purchasing\Actions\ReceiveGoods;
use App\Modules\Purchasing\PurchasePlanCommands;
use App\Support\Decimal\Quantity;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Core\SaleReturns\SaleReturnTestCase;

/** Native operational commands establish fixtures only; ST005 exposes reads and CSV. */
final class ProductCatalogPageTest extends SaleReturnTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->withoutVite();
        $this->product->update(['code' => 'PC-01', 'name' => 'Bắp cải', 'is_active' => true]);
    }

    public function test_shared_catalog_admits_global_manager_without_sites_and_scoped_reader_without_quantity_rights(): void
    {
        Storage::fake('local');
        Product::factory()->create(['code' => 'PC-02', 'name' => 'Cải nghỉ bán', 'is_active' => false]);
        $image = app(StoreProductImage::class)->handle($this->actor, UploadedFile::fake()->image('cai.png', 12, 12), 'catalog-photo');
        $this->saveProduct($this->product, 'catalog-photo-link', ['image_attachment_id' => $image['attachment_id']]);
        $manager = $this->reader(['catalog.manage'], []);
        $this->actingAs($manager, 'web');
        $data = $this->data();
        $this->assertTrue($data['capabilities']['manage']);
        $this->assertSame([], $data['scope']['site_ids']);
        $this->assertSame(1, $data['summary']['active_products']['count']);
        $this->assertSame(2, $data['products']['pagination']['total']);
        foreach (['received', 'sold', 'waste'] as $metric) {
            $this->assertFalse($data['summary'][$metric]['available']);
            $this->assertNull($data['summary'][$metric]['qty']);
            $this->assertTrue(collect($data['products']['rows'])->every(fn ($row) => $row[$metric.'_qty'] === null));
        }
        $row = collect($data['products']['rows'])->where('id', $this->product->id)->sole();
        $this->assertSame('/api/office/v1/attachments/'.$image['attachment_id'], parse_url($row['image_url'], PHP_URL_PATH));
        $this->get($row['image_url'])->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->get('/crm/products')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('Crm/ProductCatalog', false)->etc());

        $inactiveSite = Site::factory()->create(['is_active' => false]);
        $reader = $this->reader(['catalog.view', 'goods-receipts.view', 'sales.view', 'stock.view'], [$this->site, $inactiveSite]);
        $this->actingAs($reader, 'web');
        $read = $this->data();
        $this->assertFalse($read['capabilities']['manage']);
        $this->assertEqualsCanonicalizing([$this->site->id, $inactiveSite->id], $read['scope']['site_ids']);
        $this->assertSame(2, $read['products']['pagination']['total']);
        $this->assertSame('0.000', $read['summary']['received']['qty']);
        $this->assertSame('0.000', $read['summary']['sold']['qty']);
        $this->assertNull($read['summary']['waste']['qty']); // stock.view alone does not grant shifts.view.
        $this->assertNull($read['summary']['waste']['rate_pct']);
        $this->assertTrue(collect($read['products']['rows'])->every(fn ($row) => $row['permissions']['edit'] === false));
        $this->get(collect($read['products']['rows'])->where('id', $this->product->id)->sole()['image_url'])->assertOk();
        foreach (['unit_cost', 'purchase_price', 'suggested_price', 'supplier_id', 'lot_id', 'source_manifest', '_access_scope', '_export_rows', 'private_export_rows'] as $field) {
            $this->assertStringNotContainsString('"'.$field.'"', json_encode($read, JSON_THROW_ON_ERROR));
        }
        $reader->sites()->detach();
        $this->getJson('/crm/products/data')->assertForbidden();
        $this->actingAs($this->reader(['goods-receipts.view', 'stock.view']), 'web');
        $this->getJson('/crm/products/data')->assertForbidden();
    }

    public function test_native_quantities_exclude_opening_adjustments_and_returns_from_receipts_and_apply_void_before_returns_to_sales(): void
    {
        $fixture = $this->quantityFixture();
        $this->actingAs($this->actor, 'web');
        $before = $this->businessState();
        $data = $this->data();
        $this->assertSame('SOLD_AFTER_VOID_BEFORE_RETURNS', $data['basis']);
        $this->assertSame(1, $data['products']['pagination']['total']);
        $this->assertSame(1, $data['summary']['active_products']['count']);
        $this->assertSame('25.000', $data['summary']['received']['qty']);
        $this->assertSame('6.000', $data['summary']['sold']['qty']);
        $this->assertSame('4.000', $data['summary']['waste']['qty']);
        $this->assertSame('16.00', $data['summary']['waste']['rate_pct']);
        $this->assertSame(['25.000', '6.000', '4.000'], [$data['products']['rows'][0]['received_qty'], $data['products']['rows'][0]['sold_qty'], $data['products']['rows'][0]['waste_qty']]);
        $this->assertTrue($data['products']['rows'][0]['availability']['received']);
        $this->assertTrue($data['products']['rows'][0]['availability']['sold']);
        $this->assertTrue($data['products']['rows'][0]['availability']['waste']);
        $this->assertSame($before, $this->businessState());

        // A committed header without its command completion cannot become a fabricated zero.
        $claim = RequestResult::query()->where('result_reference', $fixture['direct']['document_id'])->where('operation', PostAdminDirectReceipt::OPERATION)->sole();
        $claim->update(['result_payload' => null]);
        $missing = $this->data();
        $this->assertFalse($missing['summary']['received']['available']);
        $this->assertNull($missing['summary']['received']['qty']);
        $this->assertNull($missing['products']['rows'][0]['received_qty']);
        $this->assertFalse($missing['products']['rows'][0]['availability']['received']);
        $this->assertNull($missing['summary']['waste']['rate_pct']);
        $this->assertSame('6.000', $missing['summary']['sold']['qty']);
    }

    public function test_literal_search_active_filter_and_four_row_pagination_do_not_change_whole_catalog_kpis(): void
    {
        $this->catalogRows();
        $this->actingAs($this->actor, 'web');
        $all = $this->data();
        $this->assertSame(['page' => 1, 'last_page' => 2, 'total' => 6, 'per_page' => 4], $all['products']['pagination']);
        $this->assertSame(['PC-01', 'PC-02', 'PC-03', 'PC-04'], array_column($all['products']['rows'], 'code'));
        $this->assertSame(['PC-05', 'PC-06'], array_column($this->data(['page' => 2])['products']['rows'], 'code'));
        $this->assertSame(5, $all['summary']['active_products']['count']);
        foreach ([['search' => '%'], ['search' => '_'], ['active' => '0'], ['search' => 'khong-co-ket-qua']] as $filter) {
            $filtered = $this->data($filter);
            $this->assertSame($all['summary'], $filtered['summary']);
        }
        $this->assertSame(['PC-02'], array_column($this->data(['search' => '%'])['products']['rows'], 'code'));
        $this->assertSame(['PC-03'], array_column($this->data(['search' => '_'])['products']['rows'], 'code'));
        $this->assertSame(['PC-06'], array_column($this->data(['active' => '0'])['products']['rows'], 'code'));
        $this->assertSame(5, $this->data(['active' => '1'])['products']['pagination']['total']);
        $this->assertSame([], $this->data(['search' => 'khong-co-ket-qua'])['products']['rows']);
        foreach (['page=0', 'page=1.5', 'active=yes', 'search%5B%5D=bad', 'per_page=100', 'site_id='.$this->site->id] as $query) {
            $this->getJson('/crm/products/data?'.$query)->assertUnprocessable();
        }
    }

    public function test_catalog_rows_totals_and_fingerprint_share_one_snapshot_during_native_receipt_posting(): void
    {
        $this->stock(['1']);
        $supplier = Supplier::factory()->create();
        $changed = false;
        DB::listen(function (QueryExecuted $event) use ($supplier, &$changed): void {
            if (! $changed && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `products`')) {
                $changed = true;
                $this->directReceipt($supplier, '5', 'snapshot-receipt');
            }
        });
        $this->actingAs($this->actor, 'web');
        $old = $this->data();
        $this->assertTrue($changed);
        $this->assertSame('0.000', $old['summary']['received']['qty']);
        $this->assertSame('0.000', $old['products']['rows'][0]['received_qty']);
        $new = $this->data();
        $this->assertSame('5.000', $new['summary']['received']['qty']);
        $this->assertSame('5.000', $new['products']['rows'][0]['received_qty']);
        $this->assertNotSame($old['source_fingerprint'], $new['source_fingerprint']);
    }

    public function test_source_reads_recheck_current_quantity_grants_assignments_and_active_identity_before_emission(): void
    {
        $this->stock(['1']);
        $this->directReceipt(Supplier::factory()->create(), '7', 'private-received');
        $reader = $this->reader(['catalog.view', 'goods-receipts.view', 'sales.view', 'stock.view', 'shifts.view']);
        $role = $reader->roles()->sole();
        $revoked = false;
        DB::listen(function (QueryExecuted $event) use ($role, &$revoked): void {
            if (! $revoked && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `products`')) {
                $revoked = true;
                $role->permissions()->detach(Permission::query()->where('code', 'goods-receipts.view')->value('id'));
            }
        });
        $this->actingAs($reader, 'web');
        $response = $this->getJson('/crm/products/data')->assertForbidden();
        $this->assertTrue($revoked);
        $this->assertStringNotContainsString('7.000', $response->getContent());
        $masked = $this->data();
        $this->assertNull($masked['summary']['received']['qty']);
        $this->assertNull($masked['products']['rows'][0]['received_qty']);
        $reader->sites()->detach();
        $this->getJson('/crm/products/data')->assertForbidden();

        $manager = $this->reader(['catalog.manage'], []);
        $disabled = false;
        DB::listen(function (QueryExecuted $event) use ($manager, &$disabled): void {
            if (! $disabled && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `products`')) {
                $disabled = true;
                DB::table('users')->where('id', $manager->id)->update(['is_active' => false]);
            }
        });
        $this->actingAs($manager, 'web')->getJson('/crm/products/data')->assertForbidden();
        $this->assertTrue($disabled);
    }

    public function test_csv_exports_all_filtered_products_with_safe_cells_masks_and_a_current_source_fingerprint_without_writes(): void
    {
        $this->quantityFixture();
        $this->catalogRows();
        $this->actingAs($this->actor, 'web');
        $data = $this->data(['page' => 2]);
        $this->assertCount(2, $data['products']['rows']);
        $query = [...$data['filters'], 'expected_source_fingerprint' => $data['source_fingerprint']];
        $before = $this->businessState();
        $response = $this->get('/crm/products/export?'.http_build_query($query))->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')->assertHeader('X-Content-Type-Options', 'nosniff');
        $csv = $response->getContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString($data['source_fingerprint'], $csv);
        $this->assertStringContainsString("'=SUM(1,2)", $csv);
        $rows = $this->csvRows($csv);
        $this->assertSame(['PC-01', 'PC-02', 'PC-03', 'PC-04', 'PC-05', 'PC-06'], array_column($rows, 0));
        $this->assertSame(['25.000', '6.000', '4.000'], array_slice($rows[0], 2, 3));
        $this->assertSame($before, $this->businessState());
        $filtered = $this->data(['search' => '%']);
        $only = $this->get('/crm/products/export?'.http_build_query([...$filtered['filters'], 'expected_source_fingerprint' => $filtered['source_fingerprint']]))->assertOk()->getContent();
        $this->assertSame(['PC-02'], array_column($this->csvRows($only), 0));

        $reader = $this->reader(['catalog.view']);
        $this->actingAs($reader, 'web');
        $masked = $this->data();
        $maskedQuery = [...$masked['filters'], 'expected_source_fingerprint' => $masked['source_fingerprint']];
        $maskedCsv = $this->get('/crm/products/export?'.http_build_query($maskedQuery))->assertOk()->getContent();
        foreach (['25.000', '6.000', '4.000'] as $secret) {
            $this->assertStringNotContainsString($secret, $maskedCsv);
        }
        $this->assertSame(array_fill(0, 3, 'Không đủ dữ liệu hoặc quyền'), array_slice($this->csvRows($maskedCsv)[0], 2, 3));
        $reader->sites()->detach();
        $this->getJson('/crm/products/export?'.http_build_query($maskedQuery))->assertForbidden();

        $this->actingAs($this->actor, 'web');
        $this->saveProduct($this->product, 'catalog-csv-stale', ['name' => 'Bắp cải cập nhật']);
        $this->getJson('/crm/products/export?'.http_build_query($query))->assertConflict()->assertJsonPath('code', 'PRODUCT_CATALOG_SOURCE_CHANGED');
        $this->getJson('/crm/products/export')->assertUnprocessable();
        $this->getJson('/crm/products/export?expected_source_fingerprint=not-a-hash')->assertUnprocessable();
    }

    /** @return array{direct:array<string,mixed>} */
    private function quantityFixture(): array
    {
        $this->stock(['20', '10']); // Native opening stock must not become supplier receipts.
        $supplier = Supplier::factory()->create();
        $direct = $this->directReceipt($supplier, '20', 'catalog-direct');
        $commands = app(PurchasePlanCommands::class);
        $saved = $commands->save($this->actor, 'catalog-plan', ['site_id' => $this->site->id, 'supplier_id' => $supplier->id,
            'code' => 'CATALOG-PLAN', 'expected_date' => '2026-12-02',
            'lines' => [['product_id' => $this->product->id, 'planned_qty' => '5', 'expected_date' => '2026-12-02']]]);
        $commands->send($this->actor, $saved['document_id'], 'catalog-plan-send', ['site_id' => $this->site->id, 'version' => 1]);
        $plan = PurchasePlan::query()->findOrFail($saved['document_id']);
        app(ReceiveGoods::class)->handle($this->actor, $plan->id, 'catalog-field-receipt', ['site_id' => $this->site->id,
            'version' => $plan->version, 'expected_shift_id' => $this->shift, 'delivery_ref' => 'CATALOG-FIELD',
            'lines' => [['purchase_plan_line_id' => $plan->lines()->sole()->id, 'accepted_qty' => '3', 'condition' => 'SELLABLE']]]);
        $plan->refresh();
        app(PostAdminDirectReceipt::class)->receivePlan($this->actor, $plan->id, 'catalog-office-plan-receipt', ['site_id' => $this->site->id,
            'version' => $plan->version, 'delivery_ref' => 'CATALOG-OFFICE-PLAN',
            'lines' => [['purchase_plan_line_id' => $plan->lines()->sole()->id, 'accepted_qty' => '2', 'condition' => 'SELLABLE']]]);
        $voided = Sale::query()->findOrFail($this->postSale($this->confirmed($this->input('8', '10')), 'catalog-voided-sale')['document_id']);
        $this->voidSale($voided, 'catalog-void');
        $sale = Sale::query()->findOrFail($this->postSale($this->confirmed($this->input('6', '10')), 'catalog-retained-sale')['document_id']);
        $this->reprice($sale, '12', 'catalog-price-only');
        $item = $sale->items()->orderBy('line_no')->firstOrFail();
        $this->receive($sale, [['sale_item_id' => $item->id, 'qty' => '1', 'disposition' => 'DESTROY', 'waste_reason_id' => Reason::factory()->create(['type' => 'WASTE'])->id],
            ['sale_item_id' => $item->id, 'qty' => '1', 'disposition' => 'HOLD']], 'catalog-return');
        app(PostWaste::class)->handle($this->actor, 'catalog-standalone-waste', ['site_id' => $this->site->id, 'expected_shift_id' => $this->shift,
            'lines' => [['lot_id' => $this->lots[0]->id, 'condition' => 'SELLABLE', 'qty' => '1', 'reason_id' => Reason::factory()->create(['type' => 'WASTE'])->id]]]);
        $balance = StockBalance::query()->where('lot_id', $this->lots[0]->id)->where('condition', 'SELLABLE')->sole();
        app(PostAdminStockAdjustment::class)->handle($this->actor, 'catalog-admin-adjustment', ['site_id' => $this->site->id,
            'reason_text' => 'Điều chỉnh quản trị có căn cứ', 'notes' => 'Khoản tăng này không phải hàng NCC nhận mới.',
            'lines' => [['lot_id' => $this->lots[0]->id, 'condition' => 'SELLABLE', 'qty_delta' => '4',
                'expected_qty_before' => $balance->qty, 'expected_balance_version' => $balance->version, 'source_basis' => 'Kiểm tra chứng từ tồn đầu']]]);
        $count = $this->beginCount(); // stock() has created the required SITE StockLocation.
        $line = $this->countLine($count);
        $this->closeCount($this->approveCount($this->saveCount($count, [$this->lots[0]->id.'|SELLABLE' => [
            'new_waste_qty' => '2', 'actual_qty' => Quantity::of($line->book_qty)->minus(Quantity::of('2'))->toString(),
        ]])));

        return compact('direct');
    }

    /** @return array<string,mixed> */
    private function directReceipt(Supplier $supplier, string $qty, string $key): array
    {
        return app(PostAdminDirectReceipt::class)->handle($this->actor, $key, ['site_id' => $this->site->id,
            'supplier_id' => $supplier->id, 'delivery_ref' => strtoupper($key), 'lines' => [['product_id' => $this->product->id, 'accepted_qty' => $qty]]]);
    }

    private function catalogRows(): void
    {
        foreach ([2 => '100% Cải xanh', 3 => 'Cải_đỏ', 4 => 'CảiXđỏ', 5 => '=SUM(1,2)', 6 => 'Sản phẩm ngừng dùng'] as $number => $name) {
            Product::factory()->create(['code' => 'PC-0'.$number, 'name' => $name, 'is_active' => $number !== 6]);
        }
    }

    /** @param list<string> $permissions
     * @param  list<Site>|null  $sites
     */
    private function reader(array $permissions, ?array $sites = null): User
    {
        $role = Role::factory()->create();
        $role->permissions()->sync(Permission::query()->whereIn('code', $permissions)->pluck('id'));
        $reader = User::factory()->create();
        $reader->roles()->attach($role);
        $reader->sites()->attach(array_map(fn (Site $site) => $site->id, $sites ?? [$this->site]));

        return $reader;
    }

    /** @param array<string,mixed> $fields */
    private function saveProduct(Product $product, string $key, array $fields): void
    {
        $product->refresh();
        app(SaveCatalogEntry::class)->handle($this->actor, CatalogKind::Products, [
            'code' => $product->code, 'name' => $product->name, 'category' => $product->category,
            'unit' => $product->unit, 'image_attachment_id' => $product->image_attachment_id,
            'is_active' => $product->is_active, 'version' => $product->version, ...$fields,
        ], $key, $product->id);
    }

    /** @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    private function data(array $filters = []): array
    {
        return $this->getJson('/crm/products/data?'.http_build_query($filters))->assertOk()->json();
    }

    /** @return list<list<string|null>> */
    private function csvRows(string $csv): array
    {
        $parsed = array_map(fn ($line) => str_getcsv($line, ',', '"', ''), explode("\r\n", substr($csv, 3)));
        $header = array_search('Mã sản phẩm', array_column($parsed, 0), true);
        $this->assertIsInt($header);
        $this->assertSame(['Mã sản phẩm', 'Sản phẩm', 'Tổng đã nhập (kg)', 'Tổng đã bán (kg)', 'Tổng hao hụt (kg)', 'Trạng thái'], $parsed[$header]);

        return array_values(array_filter(array_slice($parsed, $header + 1), fn ($row) => count($row) === 6));
    }

    /** @return array<string,string> */
    private function businessState(): array
    {
        $state = [];
        foreach (['products', 'attachments', 'goods_receipts', 'goods_receipt_lines', 'purchase_plans', 'sales', 'sale_items', 'sale_corrections',
            'sale_returns', 'waste_documents', 'stock_events', 'stock_movements', 'stock_balances', 'request_results', 'audit_logs'] as $table) {
            $rows = DB::table($table)->get()->map(fn ($row) => json_encode((array) $row, JSON_THROW_ON_ERROR))->sort()->values()->all();
            $state[$table] = hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR));
        }

        return $state;
    }
}
