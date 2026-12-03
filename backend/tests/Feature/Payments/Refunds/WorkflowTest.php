<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Refunds;

use App\Models\CashEvent;
use App\Models\CashSession;
use App\Models\PaymentReceipt;
use App\Models\ReceivableEntry;
use App\Models\RefundObligation;
use App\Models\RefundPayout;
use App\Models\Sale;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\Refunds\Actions\CancelPayoutIntent;
use App\Modules\Payments\Refunds\Actions\PostRefundPayout;
use App\Modules\Payments\Refunds\Services\RefundObligationState;
use App\Modules\Sales\Actions\PostSale;
use Illuminate\Support\Facades\DB;

class WorkflowTest extends RefundsCommandTestCase
{
    public function test_correction_obligation_can_be_reserved_partially_paid_retried_and_cancelled_without_rewriting_b15_history(): void
    {
        $this->prepareCheckout();
        $sale = app(PostSale::class)->handle($this->actor, 'refund-retail-sale', $this->confirmCheckout($this->checkoutInput('400000', 'RETAIL')));
        $receipt = PaymentReceipt::query()->whereKey($sale['receipt_id'])->firstOrFail();
        $correction = $this->createCorrection([...$this->correctionAmountInput($receipt, '500000'), 'recipient_reference' => 'Người mua lẻ số01']);
        $this->approveCorrection($correction);
        $historical = $this->effectiveReceipt($receipt);
        $obligation = RefundObligation::query()->sole();
        $unchanged = $this->rowDigests(['sales', 'sale_items', 'sale_settlement_snapshots', 'payment_receipts', 'receipt_components', 'receivable_entries', 'customer_site_accounts']);
        $cash = CashSession::query()->findOrFail($this->checkoutSession->id);
        $cashBefore = [$cash->posted_balance, $cash->version, $cash->last_sequence];
        $intent = $this->createIntent($obligation);
        $this->assertSame(['500000', ...array_slice($cashBefore, 1)], [$cash->fresh()->posted_balance, $cash->fresh()->version, $cash->fresh()->last_sequence]);
        $this->assertSame(['0', '100000', '100000', 2], [$obligation->fresh()->paid_amount, $obligation->fresh()->remaining_amount, $obligation->fresh()->reserved_amount, $obligation->fresh()->version]);
        $input = $this->confirmationInput($intent, '60000', true);
        $result = app(PostRefundPayout::class)->handle($this->actor, 'refund-partial-post', $input);
        $this->assertSame('60000', $result['amount']);
        $this->assertSame(['60000', '40000', '0', 'PARTIALLY_PAID', 3], [$obligation->fresh()->paid_amount, $obligation->fresh()->remaining_amount,
            $obligation->fresh()->reserved_amount, $obligation->fresh()->status, $obligation->fresh()->version]);
        $this->assertSame('440000', $cash->fresh()->posted_balance);
        $this->assertSame('-60000', CashEvent::query()->where('event_type', 'REFUND_PAYOUT')->sole()->signed_amount);
        $this->assertSame($historical->manifest(), $this->effectiveReceipt($receipt)->manifest());
        $after = $this->rowDigests();
        $this->assertRefundResult($result, app(PostRefundPayout::class)->handle($this->actor, 'refund-partial-post', $input));
        $this->assertSame($after, $this->rowDigests());
        $this->assertRefundResult($result, app(PostRefundPayout::class)->handle($this->actor, 'refund-partial-post-alias', $input));
        $this->assertSame(1, RefundPayout::query()->count());
        $second = $this->createIntent($obligation->fresh(), '40000', 'refund-second-intent', 'HANDOFF-02');
        $beforeCancel = [$cash->fresh()->posted_balance, $cash->fresh()->version, $cash->fresh()->last_sequence];
        app(CancelPayoutIntent::class)->handle($this->actor, 'refund-cancel', ['schema' => 1, 'payout_intent_id' => $second->id,
            'expected_version' => 1, 'confirmed_not_delivered' => true, 'reason' => 'Xác nhận chưa giao bất kỳ tiền của lần02.']);
        $this->assertSame($beforeCancel, [$cash->fresh()->posted_balance, $cash->fresh()->version, $cash->fresh()->last_sequence]);
        $this->assertSame(['60000', '40000', '0', 5], [$obligation->fresh()->paid_amount, $obligation->fresh()->remaining_amount, $obligation->fresh()->reserved_amount, $obligation->fresh()->version]);
        $this->assertSame($unchanged, $this->rowDigests(array_keys($unchanged)));
        $state = app(ReadSnapshot::class)->run(fn () => app(RefundObligationState::class)->read($obligation->id));
        $this->assertSame('40000', $state->current['available_amount']);
        $this->assertLedgersReconcile();
    }

    public function test_received_return_reduces_stock_revenue_once_then_approval_posts_only_debt_cancel_and_refund_obligation(): void
    {
        $this->prepareCheckout();
        $sale = Sale::query()->findOrFail($this->checkout()['document_id']);
        $moneyBefore = $this->rowDigests(['cash_events', 'cash_sessions', 'receivable_entries', 'customer_site_accounts']);
        $resolution = $this->receiveReturn($sale);
        $this->assertSame('200000', $resolution->return_value);
        $this->assertSame('PENDING_REVIEW', $resolution->status);
        $this->assertSame($moneyBefore, $this->rowDigests(array_keys($moneyBefore)));
        $stockAfter = $this->rowDigests(['sales', 'sale_items', 'sale_returns', 'sale_return_lines', 'stock_events', 'stock_movements', 'stock_balances']);
        $result = $this->approveReturn($this->returnApprovalInput($resolution));
        $this->assertSame('125000', $result['refund_amount']);
        $this->assertSame('75000', $result['debt_cancel_amount']);
        $this->assertSame('1075000', $this->account()->balance);
        $this->assertSame('-75000', ReceivableEntry::query()->where('entry_type', 'RETURN_DEBT_CANCEL')->sole()->signed_amount);
        $obligation = RefundObligation::query()->findOrFail($result['refund_obligation_id']);
        $this->assertSame(['RETURN', '125000', '0', '125000'], [$obligation->source_type, $obligation->approved_amount, $obligation->paid_amount, $obligation->remaining_amount]);
        $this->assertSame(0, RefundPayout::query()->count());
        $this->assertSame($stockAfter, $this->rowDigests(array_keys($stockAfter)));
        $this->assertSame('250000', CashSession::query()->findOrFail($this->checkoutSession->id)->posted_balance);
        $this->assertSame(1, DB::table('return_financial_resolutions')->count());
        $this->assertLedgersReconcile();
    }
}
