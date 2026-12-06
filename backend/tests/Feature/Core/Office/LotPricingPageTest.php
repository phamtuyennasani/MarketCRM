<?php

declare(strict_types=1);

namespace Tests\Feature\Core\Office;

use App\Models\GoodsReceiptLine;
use App\Models\Lot;
use App\Models\Permission;
use App\Models\Product;
use App\Models\PurchasePlan;
use App\Models\RequestResult;
use App\Models\Role;
use App\Models\Site;
use App\Models\Supplier;
use App\Models\User;
use App\Modules\Inventory\Actions\PostLotCostVersion;
use App\Modules\Inventory\Actions\PostLotSalePriceSuggestion;
use App\Modules\Inventory\Actions\PostOpeningBalance;
use App\Modules\Inventory\Actions\SaveOpeningBalance;
use App\Modules\Purchasing\Actions\PostAdminDirectReceipt;
use App\Modules\Purchasing\Actions\ReceiveGoods;
use App\Modules\Purchasing\PurchasePlanCommands;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Modules\Shifts\Actions\OpenShift;
use App\Support\Clock\Clock;
use DateTimeImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Core\Reporting\ValuationTestCase;
use Tests\Support\TestSchemaLifecycle;
use Tests\Unit\Shared\FrozenClock;

/** ST-003 adapter contract; every priced source is created by a real command in the guarded sandbox. */
final class LotPricingPageTest extends ValuationTestCase
{
    private Supplier $supplier;

    private Supplier $secondSupplier;

    private Site $secondSite;

    public function test_filtered_kpis_include_sold_out_lots_zero_prices_and_all_native_price_provenance_and_history(): void
    {
        $fixture = $this->pricingFixture();
        $this->actingAs($this->actor, 'web');
        $all = $this->data(['status' => 'ALL']);
        $this->assertSame('CURRENT_STATE', $all['basis']);
        $this->assertSummary($all, 6, 3, 2);
        $this->assertSame(['page' => 1, 'last_page' => 2, 'total' => 6, 'per_page' => 4], $all['rows']['pagination']);
        $rows = $this->allRows($all);
        $this->assertSame(6, $rows->pluck('id')->unique()->count());
        $zero = $rows->where('id', $fixture['zero']->id)->sole();
        $this->assertSame('0.0000', $zero['unit_cost']);
        $this->assertSame('0.0000', $zero['sale_price']['current']['suggested_price']);
        $this->assertFalse($zero['pricing_pending']);
        $this->assertSame('OFFICE_PLAN_RECEIPT', $zero['cost_version']['source_kind']);
        $this->assertSame('OFFICE_PLAN_RECEIPT', $zero['sale_price']['current']['source_kind']);
        $opening = $rows->where('id', $fixture['opening']->id)->sole();
        $this->assertSame('OPENING', $opening['cost_version']['source_kind']);
        $this->assertSame('SALE_COMMAND', $opening['sale_price']['current']['source_kind']);
        $this->assertSame('FIELD_RECEIPT', $rows->where('id', $fixture['field']->id)->sole()['cost_version']['source_kind']);
        $saleMissing = $rows->where('id', $fixture['sale_missing']->id)->sole();
        $this->assertSame('OFFICE_DIRECT_RECEIPT', $saleMissing['cost_version']['source_kind']);
        $this->assertTrue($saleMissing['missing_sale_price']);
        $this->assertFalse($saleMissing['missing_cost']);
        $this->assertFalse($saleMissing['overdue']);
        $sold = $rows->where('id', $fixture['sold_out']->id)->sole();
        $this->assertSame('0.000', $sold['stock_qty']);
        $this->assertSame('2.000', $sold['received_qty']);
        $this->assertNull($sold['unit_cost']);
        $this->assertTrue($sold['missing_cost']);
        $this->assertSame('88888.0000', $sold['sale_price']['current']['suggested_price']);
        $this->assertTrue($sold['overdue']);
        $this->assertSame(9, $all['history']['pagination']['total']);
        $this->assertCount(4, $all['history']['data']);
        $pending = $this->data();
        $this->assertSummary($pending, 6, 3, 2);
        $this->assertSame(3, $pending['rows']['pagination']['total']);
        $availableStock = $this->data(['status' => 'ALL', 'include_sold_out' => false]);
        $this->assertSummary($availableStock, 5, 2, 1);
        $this->assertSame(5, $availableStock['rows']['pagination']['total']);
        $bySupplier = $this->data(['status' => 'ALL', 'supplier_id' => $this->supplier->id]);
        $this->assertSummary($bySupplier, 4, 3, 2);
        $this->assertSame(4, $bySupplier['rows']['pagination']['total']);
        $bySite = $this->data(['status' => 'ALL', 'site_id' => $this->secondSite->id]);
        $this->assertSummary($bySite, 1, 0, 0);
        $this->assertSame($fixture['field']->id, $bySite['rows']['data'][0]['id']);
        $this->getJson('/crm/lot-costs/suppliers?'.http_build_query(['search' => 'ST003 Alpha']))->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/crm/lot-costs/sites?'.http_build_query(['search' => 'ST003 B']))->assertOk()->assertJsonCount(1, 'data');

        $stockBefore = DB::table('stock_movements')->orderBy('id')->get()->toJson();
        $this->at('2026-12-05T11:00:00Z');
        $cost = $this->price($fixture['zero'], '1000', 'pricing-zero-next-cost');
        $sale = $this->suggest($fixture['zero'], $this->site, '2000', 1, 'pricing-zero-next-sale');
        $changed = $this->data(['status' => 'ALL']);
        $this->assertSame(11, $changed['history']['pagination']['total']);
        $costHistory = collect($changed['history']['data'])->where('id', $cost['document_id'])->sole();
        $saleHistory = collect($changed['history']['data'])->where('id', $sale['document_id'])->sole();
        foreach ([$costHistory, $saleHistory] as $history) {
            $this->assertSame('0.0000', $history['before_price']);
            $this->assertTrue($history['before_available']);
            $this->assertTrue($history['available']);
            $this->assertSame($this->actor->name, $history['actor']['name']);
        }
        $this->assertSame('COST_COMMAND', $costHistory['source_kind']);
        $this->assertSame('1000.0000', $costHistory['after_price']);
        $this->assertSame('SALE_COMMAND', $saleHistory['source_kind']);
        $this->assertSame('2000.0000', $saleHistory['after_price']);
        $this->assertSame($stockBefore, DB::table('stock_movements')->orderBy('id')->get()->toJson());
        $this->assertNotSame($all['source_fingerprint'], $changed['source_fingerprint']);
        RequestResult::query()->where('operation', 'purchasing.admin-receipt.post')->where('result_reference', $fixture['sale_missing_receipt'])
            ->update(['actor_user_id' => User::factory()->create()->id]);
        $unproven = $this->data(['status' => 'ALL']);
        $this->assertFalse($unproven['summary']['available']);
        $this->assertNull($unproven['summary']['all_count']);
        $invalid = $this->allRows($unproven)->where('id', $fixture['sale_missing']->id)->sole();
        $this->assertSame('KNOWN', $invalid['cost_status']);
        $this->assertFalse($invalid['cost_available']);
        $this->assertNull($invalid['unit_cost']);
        $this->assertNull($invalid['cost_version']);
        $this->assertFalse($invalid['permissions']['cost']);
    }

    public function test_office_cost_read_scope_supplier_masks_and_stock_filter_cannot_be_bypassed_and_grants_are_rechecked(): void
    {
        $this->pricingFixture();
        $foreign = Site::factory()->create(['code' => 'LP-PRIVATE', 'name' => 'Sạp ST003 PRIVATE']);
        $this->actor->sites()->attach($foreign);
        $this->openingAt($foreign, Product::factory()->create(), 'foreign', '1', '30');
        $this->actor->sites()->detach($foreign);
        foreach ([['costs.manage'], ['stock.view'], ['reports.view', 'sales.view']] as $permissions) {
            $this->actingAs($this->reader($permissions), 'web');
            foreach (['', '/data', '/sites', '/suppliers'] as $suffix) {
                $this->getJson('/crm/lot-costs'.$suffix)->assertForbidden();
            }
            $this->getJson('/crm/lot-costs/export?expected_source_fingerprint='.str_repeat('a', 64))->assertForbidden();
        }
        $reader = $this->reader(['costs.view', 'suppliers.manage']);
        $this->actingAs($reader, 'web');
        $masked = $this->data(['status' => 'ALL', 'include_sold_out' => false]);
        $this->assertSame(6, $masked['rows']['pagination']['total']);
        $this->assertTrue($masked['filters']['include_sold_out']);
        $this->assertFalse($masked['scope']['can_filter_sold_out']);
        foreach ($this->allRows($masked) as $row) {
            $this->assertFalse($row['stock_available']);
            $this->assertNull($row['received_qty']);
            $this->assertNull($row['stock_qty']);
            $this->assertFalse($row['supplier_available']);
            $this->assertNull($row['supplier']);
            $this->assertFalse($row['permissions']['cost']);
            $this->assertFalse($row['permissions']['sale']);
        }
        $this->getJson('/crm/lot-costs/data?supplier_id='.$this->supplier->id)->assertForbidden();
        $this->getJson('/crm/lot-costs/suppliers')->assertForbidden();
        $this->getJson('/crm/lot-costs/data?site_id='.$foreign->id)->assertForbidden();
        $this->getJson('/crm/lot-costs/sites?search=PRIVATE')->assertOk()->assertJsonCount(0, 'data');
        foreach (['status=KNOWN', 'sort=lot_code', 'page=0'] as $query) {
            $this->getJson('/crm/lot-costs/data?'.$query)->assertUnprocessable();
        }
        $reader = $this->reader(['costs.view', 'stock.view', 'suppliers.view']);
        $role = $reader->roles()->sole();
        $revoked = false;
        DB::listen(function (QueryExecuted $event) use ($role, &$revoked): void {
            if (! $revoked && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `lots`')) {
                $revoked = true;
                $role->permissions()->detach(Permission::query()->where('code', 'suppliers.view')->value('id'));
            }
        });
        $this->actingAs($reader, 'web')->getJson('/crm/lot-costs/data?status=ALL')->assertForbidden();
        $this->assertTrue($revoked);
        $this->assertNull($this->data(['status' => 'ALL'])['rows']['data'][0]['supplier']);
    }

    public function test_price_versions_history_and_pending_kpi_share_one_snapshot_during_a_native_price_command(): void
    {
        $this->openingSetup();
        $this->supplier = Supplier::factory()->create();
        [$pending] = $this->directAt($this->site, Product::factory()->create(), $this->supplier, 'snapshot', '10', null, '20000');
        $changed = false;
        DB::listen(function (QueryExecuted $event) use ($pending, &$changed): void {
            if (! $changed && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `lots`')) {
                $changed = true;
                $this->price($pending, '1000', 'pricing-during-read');
            }
        });
        $this->actingAs($this->actor, 'web');
        $before = $this->data(['status' => 'ALL']);
        $this->assertTrue($changed);
        $this->assertSame(1, $before['summary']['pending_count']);
        $beforeRow = collect($before['rows']['data'])->where('id', $pending->id)->sole();
        $this->assertSame(1, $beforeRow['version']);
        $this->assertNull($beforeRow['unit_cost']);
        $this->assertSame(3, $before['history']['pagination']['total']);
        $after = $this->data(['status' => 'ALL']);
        $afterRow = collect($after['rows']['data'])->where('id', $pending->id)->sole();
        $this->assertSame(0, $after['summary']['pending_count']);
        $this->assertSame(2, $afterRow['version']);
        $this->assertSame('1000.0000', $afterRow['unit_cost']);
        $this->assertSame('COST_COMMAND', $afterRow['cost_version']['source_kind']);
        $this->assertSame(4, $after['history']['pagination']['total']);
        $this->assertNotSame($before['source_fingerprint'], $after['source_fingerprint']);
    }

    public function test_csv_exports_the_full_filtered_snapshot_with_safe_cells_no_private_rows_or_writes_and_rejects_stale_prices(): void
    {
        $fixture = $this->pricingFixture();
        DB::table('sites')->whereIn('id', [$this->site->id, $this->secondSite->id])->update(['name' => '=HYPERLINK("https://example.invalid")']);
        DB::table('suppliers')->whereIn('id', [$this->supplier->id, $this->secondSupplier->id])->update(['name' => ' +SUM(1,2)']);
        $this->actingAs($this->actor, 'web');
        $data = $this->data(['status' => 'ALL', 'page' => 2]);
        $this->assertCount(2, $data['rows']['data']);
        $this->assertArrayNotHasKey('_export_rows', $data);
        $this->assertArrayNotHasKey('private_export_rows', $data);
        $allRows = $this->allRows($this->data(['status' => 'ALL']));
        $query = [...$data['filters'], 'expected_source_fingerprint' => $data['source_fingerprint']];
        $before = $this->digests();
        $response = $this->get('/crm/lot-costs/export?'.http_build_query($query))->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')->assertHeader('X-Content-Type-Options', 'nosniff');
        $csv = $response->getContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString("' +SUM(1,2)", $csv);
        $this->assertStringContainsString($data['source_fingerprint'], $csv);
        $parsed = array_map(fn ($line) => str_getcsv($line, ',', '"', ''), explode("\r\n", substr($csv, 3)));
        $header = array_search('Mã lô', array_column($parsed, 0), true);
        $this->assertIsInt($header);
        $exported = array_values(array_filter(array_slice($parsed, $header + 1), fn ($row) => count($row) === 11));
        $this->assertSame(6, count($exported));
        $this->assertEqualsCanonicalizing($allRows->pluck('lot_code')->all(), array_column($exported, 0));
        $zero = collect($exported)->first(fn ($row) => $row[0] === $fixture['zero']->lot_code);
        $this->assertSame('0.0000', $zero[6]);
        $this->assertSame('0.0000', $zero[7]);
        $this->assertSame('Đã chốt', $zero[8]);
        $this->assertSame('Đang chờ cập nhật', $zero[9]);
        $this->assertSame($before, $this->digests());
        $this->price($this->lots[0], '1500', 'pricing-csv-source-changed');
        $this->getJson('/crm/lot-costs/export?'.http_build_query($query))->assertConflict()->assertJsonPath('code', 'LOT_PRICING_SOURCE_CHANGED');
        $this->getJson('/crm/lot-costs/export')->assertUnprocessable();
    }

    /** @return array<string,mixed> */
    private function pricingFixture(): array
    {
        $opening = $this->openingSetup();
        $this->supplier = Supplier::factory()->create(['name' => 'NCC ST003 Alpha']);
        $this->secondSupplier = Supplier::factory()->create(['name' => 'NCC ST003 Beta']);
        $period = app(CreateBusinessPeriod::class)->handle($this->actor, 'pricing-period', ['start_date' => '2026-12-02', 'end_date' => '2026-12-03']);
        app(ActivateBusinessPeriod::class)->handle($this->actor, 'pricing-period-active', ['business_period_id' => $period['document_id'], 'version' => 1]);
        $this->shift = $this->open($this->site, $period['document_id'], 'main');
        [$pending] = $this->directAt($this->site, Product::factory()->create(), $this->supplier, 'pending', '10', null, '20000');
        $zeroPlan = $this->planAt($this->site, Product::factory()->create(), $this->supplier, 'zero', '5', '77777', '88888');
        $zeroResult = app(PostAdminDirectReceipt::class)->receivePlan($this->actor, $zeroPlan->id, 'pricing-office-plan-zero',
            ['site_id' => $this->site->id, 'version' => $zeroPlan->version, 'delivery_ref' => 'LP-ZERO',
                'lines' => [['purchase_plan_line_id' => $zeroPlan->lines()->sole()->id, 'accepted_qty' => '5', 'unit_cost' => '0', 'suggested_sale_price' => '0']]]);
        $zero = $this->receiptLot($zeroResult['document_id']);
        $soldProduct = Product::factory()->create();
        $soldPlan = $this->planAt($this->site, $soldProduct, $this->supplier, 'sold', '2', '99999', '88888');
        $soldResult = app(ReceiveGoods::class)->handle($this->actor, $soldPlan->id, 'pricing-field-sold',
            ['site_id' => $this->site->id, 'expected_shift_id' => $this->shift, 'version' => $soldPlan->version,
                'lines' => [['purchase_plan_line_id' => $soldPlan->lines()->sole()->id, 'accepted_qty' => '2']]]);
        $soldOut = $this->receiptLot($soldResult['document_id']);
        $this->postSale($this->confirmed([...$this->input(), 'groups' => [['product_id' => $soldProduct->id, 'total_qty' => '2', 'unit_price' => '10000']]]), 'pricing-exhausted');
        [$saleMissing, $saleMissingReceipt] = $this->directAt($this->site, Product::factory()->create(), $this->supplier, 'missing-sale', '4', '25', null);
        $this->secondSite = Site::factory()->create(['code' => 'LP-S2', 'name' => 'Sạp ST003 B']);
        $this->actor->sites()->attach($this->secondSite);
        $this->openingAt($this->secondSite, null, 'second', '0', null);
        $secondShift = $this->open($this->secondSite, $period['document_id'], 'second');
        $fieldPlan = $this->planAt($this->secondSite, Product::factory()->create(), $this->secondSupplier, 'field', '3', '99999', '75');
        $fieldResult = app(ReceiveGoods::class)->handle($this->actor, $fieldPlan->id, 'pricing-field-known',
            ['site_id' => $this->secondSite->id, 'expected_shift_id' => $secondShift, 'version' => $fieldPlan->version,
                'lines' => [['purchase_plan_line_id' => $fieldPlan->lines()->sole()->id, 'accepted_qty' => '3', 'unit_cost' => '50']]]);
        $field = $this->receiptLot($fieldResult['document_id']);
        $this->at('2026-12-05T10:00:00Z');

        return ['opening' => $opening, 'pending' => $pending, 'zero' => $zero, 'sold_out' => $soldOut,
            'sale_missing' => $saleMissing, 'sale_missing_receipt' => $saleMissingReceipt, 'field' => $field];
    }

    private function openingSetup(): Lot
    {
        $this->site->update(['code' => 'LP-S1', 'name' => 'Sạp ST003 A']);
        $opening = $this->openingAt($this->site, $this->product, 'main', '6', '1000');
        $this->lots = [$opening];
        $this->suggest($opening, $this->site, '0', 0, 'pricing-opening-sale');

        return $opening;
    }

    private function openingAt(Site $site, ?Product $product, string $key, string $qty, ?string $cost): ?Lot
    {
        $saved = app(SaveOpeningBalance::class)->handle($this->actor, 'pricing-opening-save-'.$key,
            ['site_id' => $site->id, 'code' => 'LP-OPENING-'.$key, 'opening_at' => '2026-12-01T16:00:00Z',
                'count_confirmed' => true, 'counted_total_qty' => $qty,
                'lines' => $product === null ? [] : [['lot_code' => 'LP-LOT-'.$key, 'product_id' => $product->id,
                    'condition' => 'SELLABLE', 'qty' => $qty, 'origin_received_at' => '2026-12-01T03:00:00Z', 'unit_cost' => $cost]]]);
        app(PostOpeningBalance::class)->handle($this->actor, 'pricing-opening-post-'.$key, ['opening_balance_id' => $saved['document_id'], 'version' => 1]);

        return $product === null ? null : Lot::query()->where('opening_balance_id', $saved['document_id'])->sole();
    }

    private function open(Site $site, string $period, string $key): string
    {
        return app(OpenShift::class)->handle($this->actor, 'pricing-shift-'.$key, ['site_id' => $site->id, 'business_period_id' => $period])['document_id'];
    }

    /** @return array{Lot,string} */
    private function directAt(Site $site, Product $product, Supplier $supplier, string $key, string $qty, ?string $cost, ?string $sale): array
    {
        $result = app(PostAdminDirectReceipt::class)->handle($this->actor, 'pricing-direct-'.$key,
            ['site_id' => $site->id, 'supplier_id' => $supplier->id, 'delivery_ref' => 'LP-'.$key,
                'lines' => [['product_id' => $product->id, 'accepted_qty' => $qty, 'unit_cost' => $cost, 'suggested_sale_price' => $sale]]]);

        return [$this->receiptLot($result['document_id']), $result['document_id']];
    }

    private function planAt(Site $site, Product $product, Supplier $supplier, string $key, string $qty, string $expected, string $sale): PurchasePlan
    {
        $commands = app(PurchasePlanCommands::class);
        $saved = $commands->save($this->actor, 'pricing-plan-save-'.$key, ['site_id' => $site->id, 'supplier_id' => $supplier->id,
            'code' => 'LP-PLAN-'.$key, 'expected_date' => '2026-12-03',
            'lines' => [['product_id' => $product->id, 'planned_qty' => $qty, 'expected_date' => '2026-12-03',
                'optional_expected_cost' => $expected, 'proposed_sale_price' => $sale]]]);
        $commands->send($this->actor, $saved['document_id'], 'pricing-plan-send-'.$key, ['site_id' => $site->id, 'version' => $saved['version']]);

        return PurchasePlan::query()->findOrFail($saved['document_id']);
    }

    private function receiptLot(string $receipt): Lot
    {
        $line = GoodsReceiptLine::query()->where('goods_receipt_id', $receipt)->sole();

        return Lot::query()->where('origin_receipt_line_id', $line->id)->sole();
    }

    /** @return array<string,mixed> */
    private function price(Lot $lot, string $price, string $key): array
    {
        return app(PostLotCostVersion::class)->handle($this->actor, $lot->id, $key,
            ['site_id' => $this->site->id, 'version' => $lot->fresh()->version, 'unit_cost' => $price, 'reason' => 'Xác nhận giá vốn theo lô']);
    }

    /** @return array<string,mixed> */
    private function suggest(Lot $lot, Site $site, string $price, int $version, string $key): array
    {
        return app(PostLotSalePriceSuggestion::class)->handle($this->actor, $lot->id, $key,
            ['site_id' => $site->id, 'suggested_price' => $price, 'expected_version' => $version, 'reason' => 'Xác nhận giá bán dự kiến']);
    }

    /** @param list<string> $permissions */
    private function reader(array $permissions): User
    {
        $role = Role::factory()->create();
        $role->permissions()->sync(Permission::query()->whereIn('code', $permissions)->pluck('id'));
        $reader = User::factory()->create();
        $reader->roles()->attach($role);
        $reader->sites()->attach($this->actor->sites()->pluck('sites.id'));

        return $reader;
    }

    /** @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    private function data(array $filters = []): array
    {
        return $this->getJson('/crm/lot-costs/data?'.http_build_query($filters))->assertOk()->json();
    }

    /** @param array<string,mixed> $data
     * @return Collection<int,array<string,mixed>>
     */
    private function allRows(array $data): Collection
    {
        $rows = $data['rows']['data'];
        for ($page = 2; $page <= $data['rows']['pagination']['last_page']; $page++) {
            $rows = [...$rows, ...$this->data([...$data['filters'], 'page' => $page])['rows']['data']];
        }

        return collect($rows);
    }

    /** @param array<string,mixed> $data */
    private function assertSummary(array $data, int $all, int $pending, int $overdue): void
    {
        $this->assertTrue($data['summary']['available']);
        $this->assertSame($all, $data['summary']['all_count']);
        $this->assertSame($pending, $data['summary']['pending_count']);
        $this->assertSame($overdue, $data['summary']['overdue_count']);
    }

    private function at(string $time): void
    {
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable($time)));
        foreach (app('router')->getRoutes() as $route) {
            $route->flushController();
        }
    }

    /** @return array<string,string> */
    private function digests(): array
    {
        $result = [];
        foreach (TestSchemaLifecycle::tableListing(DB::connection()) as $table) {
            $rows = DB::table($table)->get()->map(fn ($record): string => json_encode((array) $record, JSON_THROW_ON_ERROR))->sort()->values()->all();
            $result[$table] = hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR));
        }

        return $result;
    }
}
