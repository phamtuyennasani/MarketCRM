<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Refunds;

use App\Models\CashSession;
use App\Models\ReceivableEntry;
use App\Models\RefundObligation;
use App\Models\RefundPayout;
use App\Models\Sale;
use App\Modules\Payments\Refunds\Actions\ApproveReturnResolution;
use App\Modules\Payments\Refunds\Actions\CancelPayoutIntent;
use App\Modules\Payments\Refunds\Actions\CreatePayoutIntent;
use App\Modules\Payments\Refunds\Actions\PostRefundPayout;
use App\Modules\Payments\Refunds\Actions\PreviewRefundPayoutIntent;
use App\Modules\Payments\Refunds\Actions\PreviewReturnResolution;
use App\Modules\Sales\Actions\PostSale;

/** Manual-approval cases import historical LEGACY_MANUAL_SPLIT checkpoints; new returns use DEBT_FIRST. */
class BusinessRulesTest extends RefundsCommandTestCase
{
    public function test_all_credit_return_can_settle_only_debt_without_creating_an_obligation_or_cash_event(): void
    {
        $this->prepareCheckout('0');
        $sale = Sale::query()->findOrFail($this->checkout('0')['document_id']);
        $resolution = $this->receiveHistoricalManualSplitReturn($sale);
        $cash = $this->rowDigests(['cash_sessions', 'cash_events']);
        $result = $this->approveReturn($this->returnApprovalInput($resolution, '0', '200000', '0', '400000'));
        $this->assertSame('SETTLED', $result['status']);
        $this->assertNull($result['refund_obligation_id']);
        $this->assertSame('200000', $this->account()->balance);
        $this->assertSame(0, RefundObligation::query()->count());
        $this->assertSame('-200000', ReceivableEntry::query()->where('entry_type', 'RETURN_DEBT_CANCEL')->sole()->signed_amount);
        $this->assertSame($cash, $this->rowDigests(array_keys($cash)));
        $this->assertLedgersReconcile();
    }

    public function test_zero_price_return_has_a_real_zero_resolution_without_empty_debt_or_payout_records(): void
    {
        $this->prepareCheckout('0');
        $result = app(PostSale::class)->handle($this->actor, 'refund-zero-sale', $this->confirmCheckout($this->checkoutInput('0', 'WHOLESALE', '10', '0')));
        $resolution = $this->receiveHistoricalManualSplitReturn(Sale::query()->findOrFail($result['document_id']));
        $this->assertSame('0', $resolution->return_value);
        $before = $this->rowDigests(['cash_sessions', 'cash_events', 'customer_site_accounts', 'receivable_entries']);
        $approved = $this->approveReturn($this->returnApprovalInput($resolution, '0', '0', '0', '0'));
        $this->assertSame('SETTLED', $approved['status']);
        $this->assertNull($approved['refund_obligation_id']);
        $this->assertNull($approved['debt_entry_id']);
        $this->assertSame($before, $this->rowDigests(array_keys($before)));
        $this->assertSame(0, RefundPayout::query()->count());
        $this->assertLedgersReconcile();
    }

    public function test_collection_after_approval_preview_requires_new_review_and_rolls_back_the_new_claim(): void
    {
        $this->prepareCheckout();
        $resolution = $this->receiveHistoricalManualSplitReturn(Sale::query()->findOrFail($this->checkout()['document_id']));
        $input = $this->returnApprovalInput($resolution);
        $input['preview_token'] = app(PreviewReturnResolution::class)->handle($this->actor, $input)['preview_token'];
        $this->collect('1', 'refund-concurrent-collection');
        $before = $this->rowDigests();
        $this->domain('REFUND_PREVIEW_STALE', fn () => app(ApproveReturnResolution::class)->handle($this->actor, 'refund-stale-approve', $input));
        $this->assertSame($before, $this->rowDigests());
        $this->assertSame('PENDING_REVIEW', $resolution->fresh()->status);
    }

    public function test_pending_reservation_is_not_paid_and_cannot_be_silently_cancelled_or_overbooked(): void
    {
        $this->prepareCheckout();
        $resolution = $this->receiveHistoricalManualSplitReturn(Sale::query()->findOrFail($this->checkout()['document_id']));
        $approved = $this->approveReturn($this->returnApprovalInput($resolution));
        $obligation = RefundObligation::query()->findOrFail($approved['refund_obligation_id']);
        $input = $this->payoutIntentInput($obligation, '100000');
        $input['preview_token'] = app(PreviewRefundPayoutIntent::class)->handle($this->actor, $input)['preview_token'];
        $intent = $this->createIntent($obligation);
        $before = $this->rowDigests();
        $this->domain('REFUND_PREVIEW_STALE', fn () => app(CreatePayoutIntent::class)->handle($this->actor, 'refund-stale-intent', $input));
        $this->domain('REFUND_INPUT_INVALID', fn () => app(CancelPayoutIntent::class)->handle($this->actor, 'refund-unconfirmed-cancel', [
            'schema' => 1, 'payout_intent_id' => $intent->id, 'expected_version' => 1, 'confirmed_not_delivered' => false, 'reason' => 'Chưa rõ đã giao.']));
        $this->assertSame($before, $this->rowDigests());
        $this->assertSame(['0', '125000', '100000'], [$obligation->fresh()->paid_amount, $obligation->fresh()->remaining_amount, $obligation->fresh()->reserved_amount]);
        $this->assertSame('PENDING_CONFIRMATION', $intent->fresh()->status);
        $this->assertSame('250000', CashSession::query()->findOrFail($this->checkoutSession->id)->posted_balance);
        $this->assertSame(0, RefundPayout::query()->count());
    }

    public function test_partial_payout_requires_exact_non_delivery_facts_and_a_new_key_cannot_change_recorded_actual_cash(): void
    {
        $this->prepareCheckout();
        $resolution = $this->receiveHistoricalManualSplitReturn(Sale::query()->findOrFail($this->checkout()['document_id']));
        $approved = $this->approveReturn($this->returnApprovalInput($resolution));
        $intent = $this->createIntent(RefundObligation::query()->findOrFail($approved['refund_obligation_id']));
        $before = $this->rowDigests();
        $this->domain('REFUND_REMAINDER_CONFIRMATION_REQUIRED', fn () => app(PostRefundPayout::class)->handle($this->actor, 'refund-partial-uncertain', $this->confirmationInput($intent, '60000')));
        $this->assertSame($before, $this->rowDigests());
        app(PostRefundPayout::class)->handle($this->actor, 'refund-partial-confirmed', $this->confirmationInput($intent, '60000', true));
        $posted = $this->rowDigests();
        $this->domain('REFUND_INTENT_FACTS_CHANGED', fn () => app(PostRefundPayout::class)->handle($this->actor, 'refund-partial-forged-alias', $this->confirmationInput($intent, '70000', true)));
        $this->assertSame($posted, $this->rowDigests());
        $this->assertSame(1, RefundPayout::query()->count());
    }
}
