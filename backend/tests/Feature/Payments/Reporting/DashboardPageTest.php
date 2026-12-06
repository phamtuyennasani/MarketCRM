<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Reporting;

use App\Models\Permission;
use App\Models\RefundObligation;
use App\Models\ReturnFinancialResolution;
use App\Models\Sale;
use App\Models\Site;
use App\Modules\Inventory\Actions\ApproveStockCount;
use App\Modules\Inventory\Actions\ChangeStockCondition;
use App\Modules\Inventory\Actions\PostLotCostVersion;
use App\Modules\Inventory\Actions\SubmitStockCount;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\Refunds\Actions\PostRefundPayout;
use App\Modules\Reporting\Financial\Services\ReceiptReportData;
use App\Modules\Reporting\Services\SalesReportData;
use App\Modules\Sales\Actions\VoidSale;
use App\Modules\Sales\Services\SaleCorrectionState;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Support\Clock\Clock;
use App\Support\Crm\DashboardCsv;
use App\Support\Crm\DashboardFilters;
use App\Support\Crm\DashboardReadModel;
use DateTimeImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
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
        $this->customer->update(['name' => 'KH kiểm chứng riêng tư ST001']);
        $this->prepareCheckout();
        $this->at('2026-12-03T10:00:00Z');
        $sale = $this->checkout('1400000');
        $this->receiveReturn(Sale::query()->findOrFail($sale['document_id']));
        $beforePayout = app(Clock::class)->now()->format('Y-m-d\TH:i:s.u\Z');
        $this->at('2026-12-03T11:00:00Z');
        $intent = $this->createIntent(RefundObligation::query()->sole(), '50000');
        app(PostRefundPayout::class)->handle($this->actor, 'dashboard-preview-paid', $this->confirmationInput($intent, '50000'));
        $period = app(CreateBusinessPeriod::class)->handle($this->actor, 'dashboard-next-period', ['start_date' => '2026-12-04', 'end_date' => '2026-12-05']);
        app(ActivateBusinessPeriod::class)->handle($this->actor, 'dashboard-next-active', ['business_period_id' => $period['document_id'], 'version' => 1]);
        $this->at('2026-12-04T10:00:00Z');
        $data = $this->dashboard();
        $this->assertSame($period['document_id'], $data['selected_period']['id']);
        $this->assertSame('0', $data['kpis']['return_debt_offset']['amount']);
        $this->assertSame('150000', $data['alerts']['refund_outstanding']['amount']);
        $this->assertSame(1, $data['alerts']['refund_outstanding']['count']);
        $this->assertSame('ALL_PERIODS', $data['alerts']['refund_outstanding']['period_basis']);
        $this->assertTrue($data['alerts']['refund_outstanding']['return_only']);
        $this->assertSame(['source_type' => 'RETURN', 'customer_name' => $this->customer->name, 'customer_name_available' => true,
            'obligation_amount' => '200000', 'paid_amount' => '50000', 'remaining_amount' => '150000'], $data['alerts']['refund_outstanding']['preview']);
        $past = $this->dashboard(['as_of' => $beforePayout]);
        $this->assertSame('0', $past['alerts']['refund_outstanding']['preview']['paid_amount']);
        $this->assertSame('200000', $past['alerts']['refund_outstanding']['preview']['remaining_amount']);
        foreach ([[], ['customers.manage']] as $extra) {
            $reader = $this->cashActor(['reports.view', 'sales.view', 'payments.view', ...$extra]);
            $masked = app(DashboardReadModel::class)->read($reader, app(DashboardFilters::class)->parse([]));
            $this->assertNull($masked['alerts']['refund_outstanding']['preview']['customer_name']);
            $this->assertFalse($masked['alerts']['refund_outstanding']['preview']['customer_name_available']);
            $this->assertSame('50000', $masked['alerts']['refund_outstanding']['preview']['paid_amount']);
            $this->assertStringNotContainsString($this->customer->name, json_encode($masked, JSON_THROW_ON_ERROR));
        }
        $viewer = $this->cashActor(['reports.view', 'sales.view', 'payments.view', 'customers.view']);
        $viewerRole = $viewer->roles()->sole();
        $permission = Permission::query()->where('code', 'customers.view')->sole();
        $revoked = false;
        DB::listen(function ($event) use ($viewerRole, $permission, &$revoked): void {
            if (! $revoked && $event->connectionName === 'mysql_report' && str_contains($event->sql, 'from `customers`')) {
                $revoked = true;
                $viewerRole->permissions()->detach($permission);
            }
        });
        $this->expectException(AuthorizationException::class);
        app(DashboardReadModel::class)->read($viewer, app(DashboardFilters::class)->parse([]));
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
        $response->assertJsonPath('alerts.refund_outstanding.return_only', false);
        $foreign = Site::factory()->create();
        $this->getJson('/crm/dashboard/data?site_id='.$foreign->id)->assertForbidden();
        $this->actingAs($this->cashActor(['reports.view']), 'web');
        $this->getJson('/crm/dashboard/data')->assertForbidden();
    }

    public function test_legacy_stock_only_sale_has_unavailable_cash_and_credit_instead_of_fake_zero(): void
    {
        $this->stock(['3', '2', '2']);
        DB::table('lots')->whereIn('id', array_map(fn ($lot) => $lot->id, $this->lots))->update(['cost_due_date' => '2026-12-01']);
        $this->postSale($this->confirmed($this->input('1')));
        $data = $this->dashboard();
        $this->assertSame('15000', $data['kpis']['net_sales']['amount']);
        $this->assertFalse($data['kpis']['checkout_collected']['available']);
        $this->assertNull($data['kpis']['checkout_collected']['amount']);
        $this->assertNull($data['kpis']['new_debt']['purchase_count']);
        $this->assertSame('MISSING_SETTLEMENT_COVERAGE', $data['kpis']['new_debt']['unavailable_reason']);
        $this->assertNull($data['sites']['data'][0]['checkout_collected_amount']);
        $this->assertSame(['SALE-LOT-1', 'SALE-LOT-2'], $data['alerts']['pending_costs']['overdue_lot_codes']);
        $this->assertSame(1, $data['alerts']['pending_costs']['overdue_more_count']);
        $this->assertStringContainsString('Đang bán', app(DashboardCsv::class)->contents($data));
        $beforeHold = $data['as_of'];
        $this->at('2026-12-02T11:00:00Z');
        app(ChangeStockCondition::class)->handle($this->actor, 'dashboard-preview-hold', ['site_id' => $this->site->id,
            'expected_shift_id' => $this->shift, 'from_condition' => 'SELLABLE', 'to_condition' => 'HOLD',
            'reason' => 'Tách lô để kiểm tra chất lượng', 'lines' => [['lot_id' => $this->lots[0]->id, 'qty' => '1']]]);
        $held = $this->dashboard();
        $this->assertSame([$this->site->name], $held['alerts']['held_stock']['site_names']);
        $this->assertSame(1, $held['alerts']['held_stock']['site_count']);
        $this->assertSame([], $this->dashboard(['as_of' => $beforeHold])['alerts']['held_stock']['site_names']);
        $count = $this->saveCount($this->beginCount(), [$this->lots[0]->id.'|SELLABLE' => ['actual_qty' => '0.000']]);
        $draft = $this->dashboard();
        $this->assertSame(0, $draft['sites']['totals']['pending_stock_count']);
        $this->assertSame('DRAFT', $draft['sites']['data'][0]['shift']['stock_count_status']);
        $this->assertNull($draft['alerts']['pending_reviews']['preview']);
        $this->assertStringContainsString('Đang kiểm kê', app(DashboardCsv::class)->contents($draft));
        app(SubmitStockCount::class)->handle($this->actor, $count->id, 'dashboard-submit-count', ['version' => $count->version]);
        $submitted = $this->dashboard();
        $this->assertSame(1, $submitted['sites']['totals']['pending_stock_count']);
        $this->assertSame(1, $submitted['alerts']['pending_reviews']['stock_count']);
        $this->assertSame('SUBMITTED', $submitted['sites']['data'][0]['shift']['stock_count_status']);
        $this->assertSame(['kind' => 'STOCK', 'site_name' => $this->site->name, 'product_name' => $this->product->name,
            'variance_qty' => '-1.000'], $submitted['alerts']['pending_reviews']['preview']);
        $this->assertStringContainsString('Chờ duyệt kiểm kê', app(DashboardCsv::class)->contents($submitted));
        app(ApproveStockCount::class)->handle($this->actor, $count->id, 'dashboard-csv-approved', ['version' => $count->fresh()->version]);
        $this->closeCount($count->fresh());
        $this->assertStringContainsString('Đã chốt ca', app(DashboardCsv::class)->contents($this->dashboard()));
        $manager = $this->cashActor(['reports.view', 'sales.view', 'costs.manage']);
        $restricted = app(DashboardReadModel::class)->read($manager, app(DashboardFilters::class)->parse([]));
        $this->assertFalse($restricted['alerts']['pending_costs']['available']);
        $this->assertNull($restricted['alerts']['pending_costs']['count']);
        $this->assertSame([], $restricted['alerts']['pending_costs']['overdue_lot_codes']);
    }

    public function test_refund_alert_keeps_correction_and_mixed_sources_without_changing_amounts(): void
    {
        $receipt = $this->prepareCorrectionReceipt('1000000', '300000', '100000');
        $this->at('2026-12-03T10:00:00Z');
        $this->approveCorrection($this->createCorrection($this->correctionCustomerInput($receipt)));
        $correction = $this->dashboard()['alerts']['refund_outstanding'];
        $this->assertFalse($correction['return_only']);
        $this->assertSame('CORRECTION', $correction['preview']['source_type']);
        $this->assertSame('200000', $correction['amount']);
        $sale = $this->checkout('1400000', 'dashboard-mixed-refund-sale');
        $this->receiveReturn(Sale::query()->findOrFail($sale['document_id']));
        $mixed = $this->dashboard()['alerts']['refund_outstanding'];
        $this->assertFalse($mixed['return_only']);
        $this->assertSame(2, $mixed['count']);
        $this->assertSame('400000', $mixed['amount']);
    }

    public function test_void_refund_is_not_classified_as_goods_return_even_when_source_group_is_return(): void
    {
        $this->prepareCheckout('0');
        $this->at('2026-12-03T10:00:00Z');
        $sale = Sale::query()->findOrFail($this->checkout('400000')['document_id']);
        $void = app(VoidSale::class)->handle($this->actor, $sale->id, 'dashboard-void-refund', [
            'site_id' => $this->site->id, 'expected_shift_id' => $this->shift,
            'reason' => 'Hủy đơn nhập nhầm, hàng chưa giao', 'confirmed_not_delivered' => true,
            'source_fingerprint' => app(SaleCorrectionState::class)->read($sale)['source_fingerprint']]);
        $resolution = ReturnFinancialResolution::query()->findOrFail($void['financial_resolution_id']);
        $this->approveReturn($this->returnApprovalInput($resolution, '400000', '0', '400000', '0'), 'dashboard-void-approve');
        $alert = $this->dashboard()['alerts']['refund_outstanding'];
        $this->assertSame('RETURN', $alert['preview']['source_type']);
        $this->assertFalse($alert['return_only']);
        $this->assertSame(1, $alert['count']);
        $this->assertSame('400000', $alert['amount']);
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
        $this->assertFalse($data['alerts']['refund_outstanding']['return_only']);
        $this->assertNull($data['alerts']['refund_outstanding']['preview']);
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
        $this->get('/')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('Crm/Dashboard')->etc());
        foreach ([['reports.view'], ['sales.view']] as $permissions) {
            $this->actingAs($this->cashActor($permissions), 'web');
            $this->get('/')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('Auth/Welcome')->etc());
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
