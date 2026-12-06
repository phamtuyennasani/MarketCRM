<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Reporting;

use App\Models\Sale;
use App\Models\Site;
use App\Modules\Inventory\Actions\PostLotCostVersion;
use App\Modules\Inventory\Actions\SubmitStockCount;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Reporting\Financial\Services\ReceiptReportData;
use App\Modules\Reporting\Services\SalesReportData;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Support\Clock\Clock;
use App\Support\Crm\DashboardFilters;
use App\Support\Crm\DashboardReadModel;
use DateTimeImmutable;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Payments\CashClose\CashCloseApiTestCase;
use Tests\Unit\Shared\FrozenClock;

/** ST-001 uses actual committed checkout/collection/return commands in the guarded test sandbox. */
final class DashboardPageTest extends CashCloseApiTestCase
{
    public function test_checkout_credit_collection_and_return_are_independent_and_reads_do_not_write(): void
    {
        $this->prepareCheckout();
        $this->at('2026-12-03T10:00:00Z');
        $this->checkout('250000');
        $this->collect('100000');
        $second = $this->checkout('0', 'dashboard-credit-only');
        $this->receiveReturn(Sale::query()->findOrFail($second['document_id']));
        $before = $this->rowDigests();
        $data = $this->dashboard();
        $this->assertSame('600000', $data['kpis']['net_sales']['amount']);
        $this->assertSame(2, $data['kpis']['net_sales']['orders_count']);
        $this->assertSame('250000', $data['kpis']['checkout_collected']['amount']);
        $this->assertSame('550000', $data['kpis']['new_debt']['amount']);
        $this->assertSame(2, $data['kpis']['new_debt']['purchase_count']);
        $this->assertSame('100000', $data['kpis']['debt_collected']['amount']);
        $this->assertSame(1, $data['kpis']['debt_collected']['receipt_count']);
        $this->assertSame('200000', $data['kpis']['return_debt_offset']['amount']);
        $this->assertSame('15.000', $data['products']['totals']['sold_qty']);
        $this->assertSame('23.000', $data['products']['totals']['stock_qty']);
        $this->assertSame('23.000', $data['sites']['data'][0]['sellable_qty']);
        $this->assertSame('CURRENT_STATE', $data['operational_basis']);
        $this->assertSame($before, $this->rowDigests());
        $serialized = json_encode($data, JSON_THROW_ON_ERROR);
        foreach (['customer_id', 'account_id', 'source_manifest', 'preview_fingerprint', 'request_result_id', 'debt_before', 'cash_before'] as $private) {
            $this->assertStringNotContainsString('"'.$private.'"', $serialized);
        }
        $legacy = app(ReadSnapshot::class)->run(fn (Connection $db) => app(SalesReportData::class)->capture($this->actor, $db,
            ['site_ids' => [$this->site->id], 'as_of' => $data['as_of']], [$data['selected_period']['id']]));
        $this->assertNotEmpty($legacy['rows'][0]['source_refs']);
    }

    public function test_prior_cutoff_keeps_original_sales_stock_and_payment_facts_after_later_activity(): void
    {
        $this->prepareCheckout();
        $this->at('2026-12-03T10:00:00Z');
        $this->checkout('250000');
        $cutoff = app(Clock::class)->now()->format('Y-m-d\TH:i:s.u\Z');
        $prior = $this->dashboard(['as_of' => $cutoff]);
        $this->at('2026-12-03T11:00:00Z');
        $this->checkout('0', 'dashboard-later');
        $this->collect('100000');
        $after = $this->dashboard(['as_of' => $cutoff]);
        $this->assertSame($prior['kpis'], $after['kpis']);
        $this->assertSame($prior['products'], $after['products']);
        $this->assertSame('28.000', $after['products']['totals']['stock_qty']);
        $this->assertSame('0', $after['kpis']['debt_collected']['amount']);
    }

    public function test_stock_and_costs_wait_for_logical_command_completion_at_the_same_cutoff_as_sales(): void
    {
        $this->prepareCheckout();
        $this->at('2026-12-03T10:00:00Z');
        $sale = $this->checkout('250000');
        $cost = app(PostLotCostVersion::class)->handle($this->actor, $this->lots[0]->id, 'dashboard-delayed-cost',
            ['site_id' => $this->site->id, 'version' => $this->lots[0]->fresh()->version, 'unit_cost' => '10000', 'reason' => 'Giá đã xác minh']);
        // Reproduce a long command: business rows were stamped at t0, completion was at t2.
        DB::table('request_results')->where('result_reference', $sale['document_id'])->where('operation', 'sales.post')
            ->update(['posted_at' => '2026-12-03 12:00:00']);
        DB::table('request_results')->where('result_reference', $cost['document_id'])->where('operation', 'inventory.lot-cost.post')
            ->update(['posted_at' => '2026-12-03 12:00:00']);
        $this->at('2026-12-03T13:00:00Z');
        $data = $this->dashboard(['as_of' => '2026-12-03T11:00:00Z']);
        $this->assertSame('0', $data['kpis']['net_sales']['amount']);
        $this->assertSame('0', $data['kpis']['checkout_collected']['amount']);
        $this->assertSame('38.000', $data['products']['totals']['stock_qty']);
        $this->assertSame(2, $data['alerts']['pending_costs']['count']);
        $current = $this->dashboard();
        $this->assertSame('400000', $current['kpis']['net_sales']['amount']);
        $this->assertSame('28.000', $current['products']['totals']['stock_qty']);
        $this->assertSame(1, $current['alerts']['pending_costs']['count']);
    }

    public function test_dashboard_receipt_candidate_period_is_applied_before_lifetime_limit_and_proof_reads(): void
    {
        $this->prepareCheckout();
        $this->at('2026-12-03T10:00:00Z');
        $this->collect('100000');
        $filters = ['site_ids' => [$this->site->id], 'as_of' => app(Clock::class)->now()->format('Y-m-d\TH:i:s.u\Z'), 'mode' => 'EFFECTIVE'];
        $queries = [];
        DB::listen(function ($event) use (&$queries): void {
            $queries[] = $event->sql;
        });
        $data = app(ReadSnapshot::class)->run(fn (Connection $db) => app(ReceiptReportData::class)->capture($db, $filters, [], originPeriodOnly: true));
        $this->assertSame([], $data['rows']);
        $this->assertSame('0', $data['summary']['debt_collection_amount']);
        $receiptQueries = array_values(array_filter($queries, fn (string $sql): bool => str_contains($sql, 'from `payment_receipts`')));
        $this->assertCount(1, $receiptQueries);
        $this->assertStringContainsString('0 = 1', $receiptQueries[0]);
        $this->assertStringContainsString('limit 20001', $receiptQueries[0]);
    }

    public function test_refund_outstanding_alert_covers_older_periods_while_return_kpi_uses_selected_period(): void
    {
        $this->prepareCheckout();
        $this->at('2026-12-03T10:00:00Z');
        $sale = $this->checkout('1400000');
        $this->receiveReturn(Sale::query()->findOrFail($sale['document_id']));
        $period = app(CreateBusinessPeriod::class)->handle($this->actor, 'dashboard-next-period', ['start_date' => '2026-12-04', 'end_date' => '2026-12-05']);
        app(ActivateBusinessPeriod::class)->handle($this->actor, 'dashboard-next-active', ['business_period_id' => $period['document_id'], 'version' => 1]);
        $this->at('2026-12-04T10:00:00Z');
        $data = $this->dashboard();
        $this->assertSame($period['document_id'], $data['selected_period']['id']);
        $this->assertSame('0', $data['kpis']['return_debt_offset']['amount']);
        $this->assertSame('200000', $data['alerts']['refund_outstanding']['amount']);
        $this->assertSame(1, $data['alerts']['refund_outstanding']['count']);
        $this->assertSame('ALL_PERIODS', $data['alerts']['refund_outstanding']['period_basis']);
    }

    public function test_sales_only_user_gets_null_financial_and_stock_sections_and_foreign_site_is_denied(): void
    {
        $this->prepareCheckout();
        $this->at('2026-12-03T10:00:00Z');
        $this->checkout();
        $reader = $this->cashActor(['reports.view', 'sales.view']);
        $this->actingAs($reader, 'web');
        $response = $this->getJson('/crm/dashboard/data')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $response->assertJsonPath('kpis.net_sales.amount', '400000')->assertJsonPath('kpis.checkout_collected.available', false)
            ->assertJsonPath('kpis.checkout_collected.amount', null)->assertJsonPath('kpis.new_debt.amount', null)
            ->assertJsonPath('alerts.held_stock.qty', null)->assertJsonPath('alerts.pending_costs.count', null)
            ->assertJsonPath('sites.data.0.shift', null)->assertJsonPath('products.totals.stock_qty', null);
        $foreign = Site::factory()->create();
        $this->getJson('/crm/dashboard/data?site_id='.$foreign->id)->assertForbidden();
        $this->actingAs($this->cashActor(['reports.view']), 'web');
        $this->getJson('/crm/dashboard/data')->assertForbidden();
    }

    public function test_legacy_stock_only_sale_has_unavailable_cash_and_credit_instead_of_fake_zero(): void
    {
        $this->stock(['3']);
        $this->postSale($this->confirmed($this->input('1')));
        $data = $this->dashboard();
        $this->assertSame('15000', $data['kpis']['net_sales']['amount']);
        $this->assertFalse($data['kpis']['checkout_collected']['available']);
        $this->assertNull($data['kpis']['checkout_collected']['amount']);
        $this->assertNull($data['kpis']['new_debt']['purchase_count']);
        $this->assertSame('MISSING_SETTLEMENT_COVERAGE', $data['kpis']['new_debt']['unavailable_reason']);
        $this->assertNull($data['sites']['data'][0]['checkout_collected_amount']);
        $count = $this->saveCount($this->beginCount());
        $draft = $this->dashboard();
        $this->assertSame(0, $draft['sites']['totals']['pending_stock_count']);
        $this->assertSame('DRAFT', $draft['sites']['data'][0]['shift']['stock_count_status']);
        app(SubmitStockCount::class)->handle($this->actor, $count->id, 'dashboard-submit-count', ['version' => $count->version]);
        $submitted = $this->dashboard();
        $this->assertSame(1, $submitted['sites']['totals']['pending_stock_count']);
        $this->assertSame(1, $submitted['alerts']['pending_reviews']['stock_count']);
        $this->assertSame('SUBMITTED', $submitted['sites']['data'][0]['shift']['stock_count_status']);
    }

    public function test_site_selectors_are_searchable_paged_scoped_and_table_totals_cover_all_sites(): void
    {
        $this->prepareCheckout();
        $this->at('2026-12-03T10:00:00Z');
        for ($i = 1; $i <= 5; $i++) {
            $site = Site::factory()->create(['code' => 'DASH-'.$i, 'name' => 'Sạp Dashboard '.$i]);
            $this->actor->sites()->attach($site);
        }
        Site::factory()->create(['code' => 'DASH-PRIVATE', 'name' => 'Không được xem']);
        $this->actingAs($this->actor, 'web');
        $this->getJson('/crm/dashboard/sites?search=Dashboard&per_page=2&page=2')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('pagination.page', 2)->assertJsonPath('pagination.last_page', 3);
        $this->getJson('/crm/dashboard/sites?search=PRIVATE')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/crm/dashboard/sites?search=%25')->assertOk()->assertJsonCount(0, 'data');
        $data = $this->dashboard(['page' => 2]);
        $this->assertCount(2, $data['sites']['data']);
        $this->assertSame(6, $data['sites']['pagination']['total']);
        $this->assertSame(1, $data['sites']['totals']['open_count']);
        $this->getJson('/crm/dashboard/periods?search=NONEXISTENT')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/crm/dashboard/periods?business_period_id='.fake()->uuid())->assertOk();
    }

    public function test_csv_matches_displayed_snapshot_and_refuses_changed_source_without_writes(): void
    {
        $this->prepareCheckout();
        $this->at('2026-12-03T10:00:00Z');
        $this->checkout();
        DB::table('sites')->where('id', $this->site->id)->update(['name' => '=HYPERLINK("https://example.invalid")']);
        $this->actingAs($this->actor, 'web');
        $data = $this->getJson('/crm/dashboard/data')->assertOk()->json();
        $query = [...$data['filters'], 'expected_source_fingerprint' => $data['source_fingerprint']];
        $before = $this->httpDigests();
        $response = $this->get('/crm/dashboard/export?'.http_build_query($query))->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertStringStartsWith("\xEF\xBB\xBF", $response->getContent());
        $this->assertStringContainsString("'=HYPERLINK", $response->getContent());
        $this->assertSame($before, $this->httpDigests());
        DB::table('sites')->where('id', $this->site->id)->update(['name' => 'Đổi tên sau khi xem']);
        $this->get('/crm/dashboard/export?'.http_build_query($query), ['Accept' => 'text/csv', 'X-Requested-With' => 'XMLHttpRequest'])
            ->assertStatus(409)->assertJsonPath('code', 'DASHBOARD_SOURCE_CHANGED');
    }

    public function test_future_cutoff_is_rejected_and_no_period_means_unavailable_sales(): void
    {
        $this->actingAs($this->actor, 'web');
        $this->getJson('/crm/dashboard/data?as_of=2099-01-01T00:00:00Z')->assertUnprocessable();
        $data = $this->dashboard();
        $this->assertNull($data['selected_period']);
        $this->assertFalse($data['kpis']['net_sales']['available']);
        $this->assertNull($data['kpis']['net_sales']['amount']);
    }

    public function test_home_uses_the_stitch_dashboard_only_for_the_report_and_sale_permission_intersection(): void
    {
        $this->actingAs($this->actor, 'web');
        $this->get('/')->assertOk()->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page->component('Crm/Dashboard')->etc());
        foreach ([['reports.view'], ['sales.view']] as $permissions) {
            $this->actingAs($this->cashActor($permissions), 'web');
            $this->get('/')->assertOk()->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page->component('Auth/Welcome')->etc());
        }
    }

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    private function dashboard(array $input = []): array
    {
        return app(DashboardReadModel::class)->read($this->actor, app(DashboardFilters::class)->parse($input));
    }

    private function at(string $instant): void
    {
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable($instant)));
    }
}
