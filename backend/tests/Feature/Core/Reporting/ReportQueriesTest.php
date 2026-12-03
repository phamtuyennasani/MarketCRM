<?php

namespace Tests\Feature\Core\Reporting;

use App\Models\Permission;
use App\Models\Product;
use App\Models\Shift;
use App\Models\ShiftCloseSnapshot;
use App\Models\Site;
use App\Modules\Inventory\Actions\PostOpeningBalance;
use App\Modules\Inventory\Actions\SaveOpeningBalance;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Reporting\Queries\ReportQuery;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Modules\Shifts\Actions\OpenShift;
use App\Support\Clock\Clock;
use DateTimeImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\AuthenticatesApiDevice;
use Tests\Unit\Shared\FrozenClock;

class ReportQueriesTest extends ValuationTestCase
{
    use AuthenticatesApiDevice;

    public function test_ac62_cost_as_of_restates_sold_out_lot_without_rewriting_closed_snapshot_or_revenue(): void
    {
        $this->stock(['2']);
        $this->postSale($this->confirmed($this->input('2')));
        $this->closeCount($this->approveCount($this->saveCount($this->beginCount())));
        $snapshot = ShiftCloseSnapshot::query()->sole()->getRawOriginal();
        $dataAt = app(Clock::class)->now()->format('Y-m-d\TH:i:s.u\Z');
        $this->at('2026-12-04T10:00:00Z');
        $one = $this->postCost('10000');
        $this->at('2026-12-05T10:00:00Z');
        $two = $this->postCost('12000', 'cost-v2');
        $input = ['as_of' => $dataAt, 'business_period_id' => Shift::query()->findOrFail($this->shift)->business_period_id];
        $missing = $this->report('sales', [...$input, 'cost_as_of' => $dataAt]);
        $v1 = $this->report('sales', [...$input, 'cost_as_of' => $one['recorded_at']]);
        $v2 = $this->report('sales', [...$input, 'cost_as_of' => $two['recorded_at']]);
        $this->assertNull($missing['summary']['costs']['net_cogs_amount']);
        $this->assertSame('2.000', $missing['summary']['costs']['missing_sales_qty']);
        $this->assertSame('20000', $v1['summary']['costs']['net_cogs_amount']);
        $this->assertSame('24000', $v2['summary']['costs']['net_cogs_amount']);
        $this->assertSame('10000', $v1['summary']['costs']['gross_profit_amount']);
        $this->assertSame('6000', $v2['summary']['costs']['gross_profit_amount']);
        foreach ([$missing, $v1, $v2] as $report) {
            $this->assertSame(1, $report['summary']['orders_count']);
            $this->assertSame('30000', $report['summary']['net_sales_amount']);
            $this->assertSame('2.000', $report['summary']['net_sold_qty']);
        }
        $this->assertSame($snapshot, ShiftCloseSnapshot::query()->sole()->getRawOriginal());
        $this->assertSame($two['cost_version_id'], $v2['cost_versions'][0]['cost_version_id']);
    }

    public function test_zero_is_complete_and_fifo_two_lines_count_one_order_ac35(): void
    {
        $this->stock(['1', '2']);
        $sale = $this->postSale($this->confirmed($this->input('2')));
        $this->postCost('0');
        $this->postCost('0', 'second-zero', 1);
        $report = $this->report();
        $this->assertSame(2, DB::table('sale_items')->where('sale_id', $sale['document_id'])->count());
        $this->assertSame(1, $report['summary']['orders_count']);
        $this->assertSame('0', $report['summary']['costs']['net_cogs_amount']);
        $this->assertSame('30000', $report['summary']['costs']['gross_profit_amount']);
        $this->assertTrue($report['summary']['costs']['complete']);
    }

    public function test_inventory_as_of_is_unchanged_after_later_sale_and_cost_cutoff_is_independent_ac36(): void
    {
        $this->stock(['5']);
        $before = app(Clock::class)->now()->format('Y-m-d\TH:i:s.u\Z');
        $this->at('2026-12-02T11:00:00Z');
        $this->postSale($this->confirmed($this->input('2')));
        $this->postCost('10000');
        $historical = $this->report('stock', ['as_of' => $before]);
        $current = $this->report('stock');
        $unpriced = $this->report('stock', ['as_of' => $before, 'cost_as_of' => $before]);
        $this->assertSame('5.000', $historical['summary']['stock']['system_stock_qty']);
        $this->assertSame('50000', $historical['summary']['costs']['inventory_value_amount']);
        $this->assertSame('3.000', $current['summary']['stock']['system_stock_qty']);
        $this->assertNull($unpriced['summary']['costs']['inventory_value_amount']);
        $this->assertSame('5.000', $unpriced['summary']['costs']['missing_stock_qty']);
    }

    public function test_overnight_sales_share_one_business_period_instead_of_midnight_calendar_days_ac39(): void
    {
        $this->stock(['5']);
        $this->at('2026-12-02T16:30:00Z');
        $this->postSale($this->confirmed($this->input('1')), 'sale-evening');
        $this->at('2026-12-02T18:00:00Z');
        $this->postSale($this->confirmed($this->input('2')), 'sale-morning');
        $report = $this->report('sales', ['business_period_id' => Shift::query()->findOrFail($this->shift)->business_period_id]);
        $this->assertSame(2, $report['summary']['orders_count']);
        $this->assertSame('3.000', $report['summary']['net_sold_qty']);
        $this->assertCount(1, $report['periods']);
        $this->assertSame('2026-12-02', $report['periods'][0]['start_date']);
        $this->assertSame('2026-12-03', $report['periods'][0]['end_date']);
    }

    public function test_costs_redact_completely_without_permission_but_sales_remain_available(): void
    {
        $this->stock(['2']);
        $this->postCost('12345.6789');
        $this->postSale($this->confirmed($this->input('1')));
        $this->revoke('costs.view');
        $report = $this->report();
        $this->assertFalse($report['cost_scope']['included']);
        $this->assertArrayNotHasKey('costs', $report['summary']);
        $this->assertArrayNotHasKey('cost_versions', $report);
        $this->assertStringNotContainsString('12345.6789', json_encode($report, JSON_THROW_ON_ERROR));
        $this->assertSame('15000', $report['summary']['net_sales_amount']);
        $this->expectException(AuthorizationException::class);
        $this->report('costs');
    }

    public function test_dashboard_customer_or_seller_filter_does_not_change_stock_and_sales_only_role_sees_no_stock(): void
    {
        $this->stock(['5']);
        $this->postSale($this->confirmed($this->input('1')));
        $report = $this->report('dashboard', ['seller_id' => fake()->uuid()]);
        $this->assertSame(0, $report['summary']['orders_count']);
        $this->assertSame('4.000', $report['summary']['stock']['system_stock_qty']);
        $this->revoke('stock.view');
        $report = $this->report('dashboard');
        $this->assertFalse($report['scope']['stock_included']);
        $this->assertArrayNotHasKey('stock', $report['summary']);
        $this->assertSame(1, $report['summary']['orders_count']);
    }

    public function test_explicit_unassigned_site_is_rejected_instead_of_leaking_its_status(): void
    {
        $this->stock(['5']);
        $this->expectException(AuthorizationException::class);
        $this->report('stock', ['site_ids' => [$this->site->id, Site::factory()->create()->id]]);
    }

    public function test_exact_values_sum_before_half_up_rounding_and_large_amounts_are_decimal_strings(): void
    {
        $this->stock(['1', '1']);
        $this->postCost('0.4000');
        $this->postCost('0.4000', 'cost-two', 1);
        $report = $this->report('stock');
        $this->assertSame('0.8000000', $report['summary']['costs']['known_inventory_value_exact7']);
        $this->assertSame('1', $report['summary']['costs']['inventory_value_amount']);
        $this->assertSame('SUM_EXACT_THEN_ROUND', $report['rounding']['aggregation']);
        $this->postCost('99999999999999.9999', 'large-cost');
        $report = $this->report('stock');
        $this->assertSame('100000000000000', $report['summary']['costs']['inventory_value_amount']);
    }

    public function test_report_connection_starts_an_immediate_read_only_snapshot_and_cleans_up_after_error(): void
    {
        $before = $this->product->name;
        $snapshot = app(ReadSnapshot::class);
        $snapshot->run(function (Connection $report) use ($before): void {
            DB::table('products')->where('id', $this->product->id)->update(['name' => 'Changed after snapshot began']);
            $this->assertSame($before, $report->table('products')->where('id', $this->product->id)->value('name'));
            $this->assertSame(1, $report->transactionLevel());
            try {
                $report->table('products')->where('id', $this->product->id)->update(['name' => 'Forbidden']);
                $this->fail('Report connection must be read only.');
            } catch (QueryException $e) {
                $this->assertSame(1792, $e->errorInfo[1]);
            }
        });
        $this->assertSame(0, DB::connection('mysql_report')->transactionLevel());
        $this->assertFalse(DB::connection('mysql_report')->getPdo()->inTransaction());
        $this->assertSame('READ-COMMITTED', DB::selectOne('SELECT @@transaction_isolation AS isolation_level')->isolation_level);
        try {
            $snapshot->run(fn () => throw new \RuntimeException('snapshot-error'));
        } catch (\RuntimeException $e) {
            $this->assertSame('snapshot-error', $e->getMessage());
        }
        $this->assertSame(0, DB::connection('mysql_report')->transactionLevel());
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_api_rejects_unsupported_filters_naive_times_and_non_sales_seller_filter(): void
    {
        $this->stock(['2']);
        $this->authenticateApiDevice($this->actor);
        $this->getJson('/api/v1/reports/stock?site_ids[]='.$this->site->id)->assertOk()->assertJsonPath('data.summary.stock.system_stock_qty', '2.000');
        foreach (['unexpected' => 'x', 'as_of' => '2026-12-02T10:00:00', 'seller_id' => $this->actor->id] as $key => $value) {
            $this->getJson('/api/v1/reports/stock?'.http_build_query(['site_ids' => [$this->site->id], $key => $value]))->assertUnprocessable();
        }
    }

    public function test_four_sites_open_at_different_times_and_midnight_does_not_change_the_period_ac57_ac58(): void
    {
        $others = Site::factory()->count(3)->create();
        foreach ($others as $index => $site) {
            $this->actor->sites()->attach($site);
            $draft = app(SaveOpeningBalance::class)->handle($this->actor, 'four-opening-'.$index, ['site_id' => $site->id,
                'code' => 'FOUR-OPEN-'.$index, 'opening_at' => '2026-12-01T16:00:00Z', 'count_confirmed' => true, 'counted_total_qty' => '2',
                'lines' => [['lot_code' => 'FOUR-LOT-'.$index, 'product_id' => $this->product->id, 'condition' => 'SELLABLE', 'qty' => '2', 'origin_received_at' => '2026-12-01T15:00:00Z']]]);
            app(PostOpeningBalance::class)->handle($this->actor, 'four-opening-post-'.$index, ['opening_balance_id' => $draft['document_id'], 'version' => 1]);
        }
        $this->stock(['5']);
        $firstSite = $this->site;
        $firstShift = $this->shift;
        $period = Shift::query()->findOrFail($firstShift)->business_period_id;
        $last = null;
        foreach ($others as $index => $site) {
            $this->at(['2026-12-02T12:00:00Z', '2026-12-02T16:00:00Z', '2026-12-02T18:00:00Z'][$index]);
            $last = app(OpenShift::class)->handle($this->actor, 'four-shift-'.$index, ['site_id' => $site->id, 'business_period_id' => $period]);
        }
        $this->postSale($this->confirmed($this->input('1')), 'four-sale-first-site');
        $this->site = $others->last();
        $this->shift = $last['document_id'];
        $this->postSale($this->confirmed($this->input('1')), 'four-sale-last-site');
        $this->closeCount($this->approveCount($this->saveCount($this->beginCount())));
        $report = app(ReportQuery::class)->read($this->actor, 'dashboard', ['site_ids' => [$firstSite->id, ...$others->modelKeys()], 'business_period_id' => $period]);
        $this->assertCount(4, $report['sites']);
        $this->assertSame(2, $report['summary']['orders_count']);
        $this->assertSame('9.000', $report['summary']['stock']['system_stock_qty']);
        $this->assertSame('1/4', $report['summary']['closure']['ratio_label']);
        $this->assertSame('INCOMPLETE', $report['summary']['closure']['status']);
        $this->assertSame([$period], array_values(array_unique(array_column($report['sites'], 'business_period_id'))));
        $this->assertSame('2026-12-02', $report['periods'][0]['start_date']);
        $this->assertSame('2026-12-03', $report['periods'][0]['end_date']);
    }

    public function test_ac35_distinct_order_total_is_not_the_sum_of_product_rows_when_one_order_has_two_products_and_lots(): void
    {
        $second = Product::factory()->create();
        $opening = app(SaveOpeningBalance::class)->handle($this->actor, 'two-products-opening', [
            'site_id' => $this->site->id, 'code' => 'TWO-PRODUCTS', 'opening_at' => '2026-12-01T16:00:00Z', 'count_confirmed' => true, 'counted_total_qty' => '7',
            'lines' => [
                ['lot_code' => 'TWO-A1', 'product_id' => $this->product->id, 'condition' => 'SELLABLE', 'qty' => '1', 'origin_received_at' => '2026-11-20T01:00:00Z'],
                ['lot_code' => 'TWO-A2', 'product_id' => $this->product->id, 'condition' => 'SELLABLE', 'qty' => '2', 'origin_received_at' => '2026-11-21T01:00:00Z'],
                ['lot_code' => 'TWO-B1', 'product_id' => $second->id, 'condition' => 'SELLABLE', 'qty' => '4', 'origin_received_at' => '2026-11-22T01:00:00Z'],
            ],
        ]);
        app(PostOpeningBalance::class)->handle($this->actor, 'two-products-post', ['opening_balance_id' => $opening['document_id'], 'version' => 1]);
        $period = app(CreateBusinessPeriod::class)->handle($this->actor, 'two-products-period', ['start_date' => '2026-12-02', 'end_date' => '2026-12-03']);
        app(ActivateBusinessPeriod::class)->handle($this->actor, 'two-products-active', ['business_period_id' => $period['document_id'], 'version' => 1]);
        $this->shift = app(OpenShift::class)->handle($this->actor, 'two-products-shift', ['site_id' => $this->site->id, 'business_period_id' => $period['document_id']])['document_id'];
        $input = $this->input('2');
        $input['groups'][] = ['product_id' => $second->id, 'total_qty' => '1', 'unit_price' => '20000'];
        $sale = $this->postSale($this->confirmed($input));
        $this->assertSame(3, DB::table('sale_items')->where('sale_id', $sale['document_id'])->count());
        $all = $this->report('sales');
        $this->assertSame(1, $all['summary']['orders_count']);
        $this->assertCount(2, $all['rows']);
        $this->assertSame(2, array_sum(array_column($all['rows'], 'orders_count')));
        $this->assertSame(1, $this->report('sales', ['product_id' => $this->product->id])['summary']['orders_count']);
        $this->assertSame(1, $this->report('sales', ['product_id' => $second->id])['summary']['orders_count']);
        $this->assertSame('4.000', $this->report('dashboard')['summary']['stock']['system_stock_qty']);
        $filtered = $this->report('dashboard', ['product_id' => $this->product->id]);
        $this->assertSame('1.000', $filtered['summary']['stock']['system_stock_qty']);
        $this->assertSame('1.000', $filtered['summary']['costs']['missing_stock_qty']);
    }

    /** @param array<string, mixed> $filters @return array<string, mixed> */
    private function report(string $kind = 'dashboard', array $filters = []): array
    {
        return app(ReportQuery::class)->read($this->actor, $kind, ['site_ids' => [$this->site->id], ...$filters]);
    }

    private function at(string $time): void
    {
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable($time)));
    }

    private function revoke(string $permission): void
    {
        $this->actor->roles()->firstOrFail()->permissions()->detach(Permission::query()->where('code', $permission)->sole()->id);
    }
}
