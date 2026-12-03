<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Reporting;

use App\Models\CashEvent;
use App\Models\CashSession;
use App\Models\SettlementCorrection;
use App\Modules\Payments\Corrections\Actions\ApproveSettlementCorrection;
use App\Modules\Receivables\Actions\PostReceivableAdjustment;
use App\Modules\Reporting\Financial\Queries\FinancialReportQuery;
use App\Modules\Sales\Actions\PostSale;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Support\Clock\Clock;
use DateTimeImmutable;
use Tests\Feature\Payments\CashClose\CashCloseCommandTestCase;
use Tests\Unit\Shared\FrozenClock;

final class AuxiliaryFinancialReportsTest extends CashCloseCommandTestCase
{
    public function test_cn30_cn52_postclose_amount_correction_explains_old_variance_without_rewriting_count_or_new_cash(): void
    {
        $receipt = $this->prepareCorrectionReceipt('2000000', '1000000');
        $oldCash = $this->checkoutSession;
        $count = $this->closeCashCount($this->beginCashCount(), '800000');
        $originPeriod = $oldCash->business_period_id;
        $frozen = $this->rowDigests(['cash_counts', 'shift_close_snapshots']);
        $newCash = $this->openNextPeriod();
        $beforeNewCash = $newCash->attributesToArray();
        $result = $this->approveCorrection($this->createCorrection($this->correctionAmountInput($receipt, '800000')));
        $source = SettlementCorrection::query()->findOrFail($result['document_id']);
        $this->assertSame(['-200000', false], [$source->retained_delta, $source->cash_projection_applied]);
        $this->assertSame($beforeNewCash, $newCash->fresh()->attributesToArray());
        $this->assertSame(['1000000', '800000', '-200000'], [$count->fresh()->expected_amount, $count->fresh()->counted_amount, $count->fresh()->difference_amount]);
        $this->assertSame($frozen, $this->rowDigests(array_keys($frozen)));
        $beforeRead = $this->rowDigests();
        $query = app(FinancialReportQuery::class);
        $origin = ['site_ids' => [$this->site->id], 'business_period_id' => $originPeriod];
        $original = $query->read($this->actor, 'pay_collections', [...$origin, 'mode' => 'ORIGINAL']);
        $effective = $query->read($this->actor, 'pay_collections', $origin);
        $activity = $query->read($this->actor, 'pay_collections', ['site_ids' => [$this->site->id], 'business_period_id' => $newCash->business_period_id]);
        $cashA = $query->read($this->actor, 'pay_cash', $origin);
        $cashB = $query->read($this->actor, 'pay_cash', ['site_ids' => [$this->site->id], 'business_period_id' => $newCash->business_period_id]);
        $this->assertSame(['1000000', '800000', '-200000'], [$original['summary']['retained_amount'], $effective['summary']['retained_amount'], $activity['summary']['correction_retained_delta']]);
        $this->assertSame([1, 2], [$original['rows'][0]['source_version'], $effective['rows'][0]['source_version']]);
        $this->assertSame(['1000000', '800000', '-200000'], [$cashA['rows'][0]['expected_amount'], $cashA['rows'][0]['counted_amount'], $cashA['rows'][0]['difference_amount']]);
        $this->assertSame(['0', '0', '0'], [$cashB['rows'][0]['expected_amount'], $cashB['summary']['applied_retained_delta'], $cashB['summary']['actual_payout_amount']]);
        $this->assertSame($beforeRead, $this->rowDigests());
        $this->assertLedgersReconcile();
    }

    public function test_cn61_open_amount_correction_replay_then_close_freezes_revision_two_and_applies_delta_once(): void
    {
        $receipt = $this->prepareCorrectionReceipt('2000000', '1000000');
        $source = $this->createCorrection($this->correctionAmountInput($receipt, '800000'));
        $input = $this->confirmCorrectionApproval($source);
        $first = app(ApproveSettlementCorrection::class)->handle($this->actor, 'b18-cn61-approve', $input);
        $afterFirst = $this->rowDigests();
        $this->assertRefundResult($first, app(ApproveSettlementCorrection::class)->handle($this->actor, 'b18-cn61-approve', $input));
        $this->assertSame($afterFirst, $this->rowDigests());
        $this->assertSame(['800000', '-200000', true], [$this->checkoutSession->fresh()->posted_balance, $source->fresh()->cash_delta, $source->fresh()->cash_projection_applied]);
        $this->assertSame('1000000', CashEvent::query()->where('event_type', 'CUSTOMER_RECEIPT')->sole()->signed_amount);
        $count = $this->closeCashCount($this->beginCashCount());
        $this->assertSame(['800000', '800000', '0'], [$count->expected_amount, $count->counted_amount, $count->difference_amount]);
        $this->assertSame([$source->id], array_column($count->source_manifest['corrections'], 'id'));
        $beforeRead = $this->rowDigests();
        $query = app(FinancialReportQuery::class);
        $scope = ['site_ids' => [$this->site->id], 'business_period_id' => $this->checkoutSession->business_period_id];
        $original = $query->read($this->actor, 'pay_collections', [...$scope, 'mode' => 'ORIGINAL']);
        $cash = $query->read($this->actor, 'pay_cash', $scope);
        $this->assertSame(['800000', 2], [$original['summary']['retained_amount'], $original['rows'][0]['source_version']]);
        $this->assertSame(['1000000', '-200000', '800000', '0'], [$cash['rows'][0]['retained_receipts_amount'], $cash['rows'][0]['applied_retained_delta'], $cash['rows'][0]['expected_amount'], $cash['summary']['actual_payout_amount']]);
        $this->assertSame($beforeRead, $this->rowDigests());
        $this->assertLedgersReconcile();
    }

    public function test_cn48_retail_tender_change_and_retained_have_one_cash_effect_without_double_subtracting_change(): void
    {
        $this->prepareCheckout();
        $sale = app(PostSale::class)->handle($this->actor, 'b18-cn48-sale', $this->confirmCheckout($this->checkoutInput('750000', 'RETAIL', '10', '50000')));
        $this->assertSame(['500000', '250000'], [$sale['retained_amount'], $sale['change_amount']]);
        $count = $this->closeCashCount($this->beginCashCount());
        $before = $this->rowDigests();
        $query = app(FinancialReportQuery::class);
        $scope = ['site_ids' => [$this->site->id], 'business_period_id' => $this->checkoutSession->business_period_id];
        $receipts = $query->read($this->actor, 'pay_collections', $scope);
        $revenue = $query->read($this->actor, 'pay_revenue', $scope);
        $cash = $query->read($this->actor, 'pay_cash', $scope);
        $this->assertSame(['750000', '250000', '500000', '500000'], [$receipts['rows'][0]['amount_tendered'], $receipts['rows'][0]['change_amount'], $receipts['summary']['current_sale_amount'], $receipts['summary']['retained_amount']]);
        $this->assertSame(['500000', 1, '10.000'], [$revenue['summary']['net_sales_amount'], $revenue['summary']['orders_count'], $revenue['summary']['net_sold_qty']]);
        $this->assertSame(['500000', '500000', '0'], [$cash['rows'][0]['retained_receipts_amount'], $cash['rows'][0]['expected_amount'], $cash['summary']['actual_payout_amount']]);
        $this->assertSame(['500000', '500000', '0'], [$count->expected_amount, $count->counted_amount, $count->difference_amount]);
        $this->assertSame('1000000', $this->account()->balance);
        $this->assertSame($before, $this->rowDigests());
        $this->assertLedgersReconcile();
    }

    public function test_cn13_cn14_single_wholesale_receipt_splits_400000_sale_and_300000_old_debt_without_counting_1400000(): void
    {
        $this->prepareCheckout('1000000');
        $sale = $this->checkout('700000', 'b18-cn13-mixed-receipt');
        $before = $this->rowDigests();
        $query = app(FinancialReportQuery::class);
        $scope = ['site_ids' => [$this->site->id], 'business_period_id' => $this->checkoutSession->business_period_id];
        $receipt = $query->read($this->actor, 'pay_collections', $scope);
        $revenue = $query->read($this->actor, 'pay_revenue', $scope);
        $debt = $query->read($this->actor, 'pay_receivables', [...$scope, 'customer_id' => $this->customer->id]);
        $cash = $query->read($this->actor, 'pay_cash', $scope);
        $this->assertSame(['400000', '300000', '700000', '700000', 1], [$receipt['summary']['current_sale_amount'], $receipt['summary']['debt_collection_amount'],
            $receipt['summary']['classified_received_amount'], $receipt['summary']['retained_amount'], $receipt['summary']['receipt_count']]);
        $this->assertSame(1, $receipt['pagination']['total']);
        $segments = array_column($receipt['rows'][0]['segments'], 'amount', 'kind');
        $this->assertSame(['400000', '300000'], [$segments['CURRENT_SALE'], $segments['DEBT_COLLECTION']]);
        $this->assertSame(['400000', 1, '10.000'], [$revenue['summary']['net_sales_amount'], $revenue['summary']['orders_count'], $revenue['summary']['net_sold_qty']]);
        $this->assertSame(['1000000', '-300000', '700000'], [$debt['summary']['opening_amount'], $debt['summary']['movement_amount'], $debt['summary']['closing_amount']]);
        $this->assertSame(['700000', '700000'], [$cash['rows'][0]['retained_receipts_amount'], $cash['rows'][0]['expected_amount']]);
        $this->assertSame($sale['receipt_id'], $receipt['rows'][0]['receipt_id']);
        $this->assertSame($before, $this->rowDigests());
        $this->assertLedgersReconcile();
    }

    public function test_cn25_cn54_later_adjustment_850000_does_not_rewrite_1000000_or_800000_historical_debt(): void
    {
        $this->prepareCheckout('1000000');
        $t0 = app(Clock::class)->now()->format('Y-m-d\TH:i:s.u\Z');
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-02T11:00:00Z')));
        $this->collect('200000', 'b18-cn25-collection');
        $query = app(FinancialReportQuery::class);
        $scope = ['site_ids' => [$this->site->id], 'customer_id' => $this->customer->id];
        $atT1 = $query->read($this->actor, 'pay_receivables', [...$scope, 'as_of' => '2026-12-02T11:00:00Z']);
        $cashBefore = $this->checkoutSession->fresh()->attributesToArray();
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-02T12:00:00Z')));
        $account = $this->account();
        $posted = app(PostReceivableAdjustment::class)->handle($this->actor, 'b18-cn25-adjustment', ['account_id' => $account->id,
            'site_id' => $this->site->id, 'version' => $account->version, 'expected_shift_id' => $this->shift,
            'code' => 'B18-CN25-ADJUST', 'signed_amount' => '50000', 'reason' => 'Đối chiếu công nợ xác nhận tăng thêm năm mươi nghìn.',
            'source_reference' => 'Biên bản điều chỉnh độc lập, không nhận hoặc chi tiền mặt.']);
        $this->assertSame('850000', $posted['balance']);
        $this->assertSame($cashBefore, $this->checkoutSession->fresh()->attributesToArray());
        $beforeRead = $this->rowDigests();
        // Resolve request-scoped services again after replacing the test Clock instance.
        $query = app(FinancialReportQuery::class);
        $old = $query->read($this->actor, 'pay_receivables', [...$scope, 'as_of' => $t0]);
        $againT1 = $query->read($this->actor, 'pay_receivables', [...$scope, 'as_of' => '2026-12-02T11:00:00Z']);
        $current = $query->read($this->actor, 'pay_receivables', [...$scope, 'as_of' => '2026-12-02T12:00:00Z']);
        $this->assertSame(['1000000', '800000', '850000'], [$old['summary']['closing_amount'], $againT1['summary']['closing_amount'], $current['summary']['closing_amount']]);
        $this->assertSame($atT1['summary'], $againT1['summary']);
        $this->assertSame($atT1['rows'], $againT1['rows']);
        $this->assertSame($atT1['source_fingerprint'], $againT1['source_fingerprint']);
        $this->assertSame(['1050000', '200000', '850000'], [$current['summary']['increase_amount'], $current['summary']['decrease_amount'], $current['summary']['closing_amount']]);
        $this->assertSame($beforeRead, $this->rowDigests());
        $this->assertLedgersReconcile();
    }

    private function openNextPeriod(): CashSession
    {
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-05T10:00:00Z')));
        $period = app(CreateBusinessPeriod::class)->handle($this->actor, 'b18-aux-next-period', ['start_date' => '2026-12-05', 'end_date' => '2026-12-06']);
        app(ActivateBusinessPeriod::class)->handle($this->actor, 'b18-aux-next-activate', ['business_period_id' => $period['document_id'], 'version' => 1]);
        $this->batch->effective_business_period_id = $period['document_id'];
        $this->checkoutSession = $this->openCash(key: 'b18-aux-next-cash');
        $this->shift = $this->checkoutSession->shift_id;

        return $this->checkoutSession;
    }
}
