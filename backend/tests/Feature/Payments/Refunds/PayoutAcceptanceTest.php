<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Refunds;

use App\Models\RefundObligation;
use App\Models\RefundPayout;
use App\Models\RefundPayoutIntent;
use App\Models\Sale;
use App\Modules\Payments\Refunds\Actions\CreatePayoutIntent;
use App\Modules\Payments\Refunds\Actions\PostRefundPayout;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

/** Manual-approval cases import historical LEGACY_MANUAL_SPLIT checkpoints; new returns use DEBT_FIRST. */
final class PayoutAcceptanceTest extends RefundsCommandTestCase
{
    public function test_cn62_pending_return_cannot_be_used_as_a_payable_then_one_full_delivery_settles_the_real_approved_obligation(): void
    {
        $this->prepareCheckout();
        $resolution = $this->receiveHistoricalManualSplitReturn(Sale::query()->findOrFail($this->checkout()['document_id']), '*');
        $this->assertSame('PENDING_REVIEW', $resolution->status);
        $this->assertNull($resolution->refund_obligation_id);
        $before = $this->rowDigests();
        try {
            app(CreatePayoutIntent::class)->handle($this->actor, 'cn62-before-approval-intent', [
                'schema' => 1, 'obligation_id' => $resolution->id, 'expected_version' => 1, 'expected_shift_id' => $this->shift,
                'amount' => '250000', 'method' => 'CASH', 'delivery_reference' => 'Hồ sơ chưa được duyệt không phải nghĩa vụ chi.']);
            $this->fail('An unapproved financial resolution cannot stand in for an approved obligation.');
        } catch (ModelNotFoundException $error) {
            $this->assertSame(RefundObligation::class, $error->getModel());
        }
        try {
            app(PostRefundPayout::class)->handle($this->actor, 'cn62-before-approval-post', [
                'schema' => 1, 'obligation_id' => $resolution->id, 'payout_intent_id' => $resolution->id, 'expected_version' => 1,
                'amount' => '250000', 'method' => 'CASH', 'delivery_reference' => 'Không có lần giao được duyệt.',
                'confirmed_delivered' => true, 'remainder_not_delivered' => false, 'remainder_reason' => null]);
            $this->fail('No payout may be posted before an approved obligation and persisted intent exist.');
        } catch (ModelNotFoundException $error) {
            $this->assertSame(RefundPayoutIntent::class, $error->getModel());
        }
        $this->assertSame($before, $this->rowDigests());
        $this->assertSame(0, RefundObligation::query()->count());
        $this->assertSame(0, RefundPayoutIntent::query()->count());
        $this->assertSame(0, RefundPayout::query()->count());
        $this->assertSame('PENDING_REVIEW', $resolution->fresh()->status);

        $approved = $this->approveReturn($this->returnApprovalInput($resolution, '250000', '150000'));
        $obligation = RefundObligation::query()->findOrFail($approved['refund_obligation_id']);
        $intent = $this->createIntent($obligation, '250000');
        $this->assertSame('250000', $this->checkoutSession->fresh()->posted_balance);
        $result = app(PostRefundPayout::class)->handle($this->actor, 'cn62-full-post', $this->confirmationInput($intent, '250000'));
        $this->assertSame('250000', $result['amount']);
        $this->assertSame(['250000', '0', '0', 'SETTLED'], [$obligation->fresh()->paid_amount, $obligation->fresh()->remaining_amount,
            $obligation->fresh()->reserved_amount, $obligation->fresh()->status]);
        $this->assertSame('0', $this->checkoutSession->fresh()->posted_balance);
        $this->assertSame(1, RefundPayout::query()->count());
        $this->assertSame(1, DB::table('cash_events')->where('event_type', 'REFUND_PAYOUT')->count());
        $this->assertLedgersReconcile();
    }
}
