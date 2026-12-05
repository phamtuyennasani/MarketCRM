<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Reporting;

use App\Models\RefundObligation;
use App\Models\Sale;
use App\Modules\Payments\Refunds\Actions\PostRefundPayout;
use App\Modules\Reporting\Financial\Queries\FinancialReportQuery;
use App\Modules\Sales\Actions\PostSale;
use Tests\Feature\Payments\CashClose\CashCloseCommandTestCase;

final class RetailRefundReportsTest extends CashCloseCommandTestCase
{
    public function test_cn48_retail_change_then_actual_return_refund_is_subtracted_once_and_does_not_reclassify_original_receipt(): void
    {
        $this->prepareCheckout();
        $sale = app(PostSale::class)->handle($this->actor, 'b18-cn48-refund-sale', $this->confirmCheckout($this->checkoutInput('750000', 'RETAIL', '10', '50000')));
        $this->assertSame(['500000', '250000'], [$sale['retained_amount'], $sale['change_amount']]);
        $resolution = $this->receiveHistoricalManualSplitReturn(Sale::query()->findOrFail($sale['document_id']), '5', 'b18-cn48-return');
        $approved = $this->approveReturn([...$this->returnApprovalInput($resolution, '250000', '0', '500000', '0'),
            'recipient_reference' => 'Người mua lẻ xuất trình phiếu gốc nhận hoàn hai trăm năm mươi nghìn.'], 'b18-cn48-refund-approve');
        $obligation = RefundObligation::query()->findOrFail($approved['refund_obligation_id']);
        $intent = $this->createIntent($obligation, '250000', 'b18-cn48-refund-intent', 'B18-CN48-ACTUAL-REFUND');
        app(PostRefundPayout::class)->handle($this->actor, 'b18-cn48-refund-post', $this->confirmationInput($intent, '250000'));
        $this->assertSame('250000', $this->checkoutSession->fresh()->posted_balance);
        $count = $this->closeCashCount($this->beginCashCount());
        $before = $this->rowDigests();
        $query = app(FinancialReportQuery::class);
        $scope = ['site_ids' => [$this->site->id], 'business_period_id' => $this->checkoutSession->business_period_id];
        $receipts = $query->read($this->actor, 'pay_collections', $scope);
        $refunds = $query->read($this->actor, 'pay_refunds', $scope);
        $cash = $query->read($this->actor, 'pay_cash', $scope);
        $revenue = $query->read($this->actor, 'pay_revenue', $scope);
        $this->assertSame(['750000', '250000', '500000', '500000', '0'], [$receipts['rows'][0]['amount_tendered'], $receipts['rows'][0]['change_amount'],
            $receipts['summary']['current_sale_amount'], $receipts['summary']['retained_amount'], $receipts['summary']['historical_refund_amount']]);
        $this->assertSame(['250000', '250000', '0'], [$refunds['summary']['approved_amount'], $refunds['summary']['actual_paid_amount'], $refunds['summary']['remaining_amount']]);
        $this->assertSame(['500000', '250000', '250000'], [$cash['rows'][0]['retained_receipts_amount'], $cash['rows'][0]['actual_payout_amount'], $cash['rows'][0]['expected_amount']]);
        $this->assertSame(['500000', '250000', '250000', '5.000', 1], [$revenue['summary']['sales_amount'], $revenue['summary']['return_amount'],
            $revenue['summary']['net_sales_amount'], $revenue['summary']['net_sold_qty'], $revenue['summary']['orders_count']]);
        $this->assertSame(['250000', '250000', '0'], [$count->expected_amount, $count->counted_amount, $count->difference_amount]);
        $this->assertSame('1000000', $this->account()->balance);
        $this->assertSame($before, $this->rowDigests());
        $this->assertLedgersReconcile();
    }
}
