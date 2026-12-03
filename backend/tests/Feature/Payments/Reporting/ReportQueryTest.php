<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Reporting;

use App\Models\Site;
use App\Modules\Reporting\Financial\Data\FinancialReportFilters;
use App\Modules\Reporting\Financial\Queries\FinancialReportQuery;
use Illuminate\Auth\Access\AuthorizationException;
use Tests\Feature\Payments\CashClose\CashCloseApiTestCase;

final class ReportQueryTest extends CashCloseApiTestCase
{
    public function test_revenue_receipt_and_debt_are_independent_literal_ledgers_in_one_real_checkout(): void
    {
        $this->prepareCheckout();
        $this->checkout();
        $before = $this->rowDigests();
        $query = app(FinancialReportQuery::class);
        $input = ['site_ids' => [$this->site->id], 'business_period_id' => $this->checkoutSession->business_period_id, 'customer_id' => $this->customer->id];
        $revenue = $query->read($this->actor, 'pay_revenue', $input);
        $receipts = $query->read($this->actor, 'pay_collections', $input);
        $debt = $query->read($this->actor, 'pay_receivables', $input);
        $this->assertSame(['400000', 1, '10.000'], [$revenue['summary']['net_sales_amount'], $revenue['summary']['orders_count'], $revenue['summary']['net_sold_qty']]);
        $this->assertSame(['250000', '0', '0', '250000'], [$receipts['summary']['current_sale_amount'], $receipts['summary']['debt_collection_amount'],
            $receipts['summary']['historical_refund_amount'], $receipts['summary']['retained_amount']]);
        $this->assertSame(['1000000', '150000', '1150000'], [$debt['summary']['opening_amount'], $debt['summary']['movement_amount'], $debt['summary']['closing_amount']]);
        $this->assertSame('ACCOUNT', $debt['rows'][0]['row_type']);
        $this->assertSame($this->customer->name, $debt['rows'][0]['customer_name']);
        $this->assertNotEmpty($debt['rows'][0]['source_refs']);
        $this->assertArrayNotHasKey('_source_manifest', $revenue);
        $this->assertSame($before, $this->rowDigests());
    }

    public function test_complete_report_fingerprint_is_identical_across_pages_and_export_capture(): void
    {
        $this->prepareCheckout();
        foreach (['100000', '200000', '300000'] as $i => $amount) {
            $this->collect($amount, 'b18-query-collection-'.$i);
        }
        $query = app(FinancialReportQuery::class);
        $first = $query->read($this->actor, 'pay_collections', ['site_ids' => [$this->site->id], 'per_page' => 1]);
        $normalized = app(FinancialReportFilters::class)->requestValues($first['filters']);
        $second = $query->read($this->actor, 'pay_collections', [...$normalized, 'page' => 2, 'per_page' => 2]);
        $export = $query->read($this->actor, 'pay_collections', $normalized, true);
        $this->assertSame($first['source_fingerprint'], $second['source_fingerprint']);
        $this->assertSame($first['source_fingerprint'], $export['source_fingerprint']);
        $this->assertSame('600000', $first['summary']['retained_amount']);
        $this->assertSame(3, $first['pagination']['total']);
        $this->assertCount(1, $first['rows']);
        $this->assertCount(3, $export['rows']);
        $this->assertArrayHasKey('_source_manifest', $export);
    }

    public function test_payment_report_reader_without_customer_sales_or_cash_rights_gets_safe_metrics_only(): void
    {
        $this->prepareCheckout();
        $this->checkout();
        $reader = $this->cashActor(['payments.view', 'reports.view']);
        $result = app(FinancialReportQuery::class)->read($reader, 'pay_collections', ['site_ids' => [$this->site->id]]);
        $row = $result['rows'][0];
        $this->assertSame('250000', $row['retained_amount']);
        $this->assertFalse($result['scope']['customer_details']);
        foreach (['sale_id', 'seller_id', 'customer_id', 'account_id', 'cash_count_id', 'cash_session_id'] as $field) {
            $this->assertArrayNotHasKey($field, $row);
        }
        foreach ($row['segments'] as $segment) {
            $this->assertArrayNotHasKey('customer_id', $segment);
            $this->assertArrayNotHasKey('account_id', $segment);
            $this->assertArrayNotHasKey('beneficiary_key', $segment);
        }
        $json = json_encode($result, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString($this->customer->id, $json);
        $this->assertStringNotContainsString($this->checkoutSession->id, $json);
        $this->assertStringNotContainsString('before_manifest', $json);
        $this->assertStringNotContainsString('request_result_id', $json);
    }

    public function test_explicit_foreign_site_is_denied_instead_of_silently_filtered_out(): void
    {
        $foreign = Site::factory()->create();
        $this->expectException(AuthorizationException::class);
        app(FinancialReportQuery::class)->read($this->actor, 'pay_collections', ['site_ids' => [$this->site->id, $foreign->id]]);
    }

    public function test_original_receipt_hides_the_cash_count_reference_from_a_reader_without_cash_view(): void
    {
        $this->prepareCheckout();
        $this->collect('100000', 'b18-private-count-collection');
        $count = $this->closeCashCount($this->beginCashCount());
        $reader = $this->cashActor(['payments.view', 'reports.view']);
        $result = app(FinancialReportQuery::class)->read($reader, 'pay_collections', ['site_ids' => [$this->site->id], 'mode' => 'ORIGINAL']);
        $this->assertSame('100000', $result['summary']['retained_amount']);
        $this->assertArrayNotHasKey('cash_count_id', $result['rows'][0]);
        $this->assertNotContains('CASH_COUNT', array_column($result['rows'][0]['source_refs'], 'type'));
        $this->assertStringNotContainsString($count->id, json_encode($result, JSON_THROW_ON_ERROR));
    }

    public function test_receiver_related_permission_does_not_grant_site_financial_reports(): void
    {
        $receiver = $this->cashActor(['cash.handover']);
        $this->expectException(AuthorizationException::class);
        app(FinancialReportQuery::class)->read($receiver, 'pay_handovers', ['site_ids' => [$this->site->id]]);
    }

    public function test_seller_filter_requires_sales_permission_in_addition_to_payment_report_permission(): void
    {
        $reader = $this->cashActor(['payments.view', 'reports.view']);
        $this->expectException(AuthorizationException::class);
        app(FinancialReportQuery::class)->read($reader, 'pay_collections', ['site_ids' => [$this->site->id], 'seller_id' => $this->actor->id]);
    }
}
