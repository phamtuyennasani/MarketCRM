<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Refunds;

use App\Models\CashEvent;
use App\Models\ReceivableEntry;
use App\Models\RefundObligation;
use App\Models\Sale;
use App\Modules\Cash\Actions\FundCashSession;
use App\Modules\Payments\Refunds\Actions\PostRefundPayout;
use App\Modules\Payments\Refunds\Actions\PreviewRefundPayoutIntent;
use App\Support\Clock\Clock;
use Illuminate\Support\Facades\DB;

/** Closed/counting states here are readiness fixtures; the real count/close transition is B17. */
/** Manual-approval cases import historical LEGACY_MANUAL_SPLIT checkpoints; new returns use DEBT_FIRST. */
final class ShiftAndCashTest extends RefundsCommandTestCase
{
    private function obligation(): RefundObligation
    {
        $this->prepareCheckout();
        $resolution = $this->receiveHistoricalManualSplitReturn(Sale::query()->findOrFail($this->checkout()['document_id']));
        $result = $this->approveReturn($this->returnApprovalInput($resolution));

        return RefundObligation::query()->findOrFail($result['refund_obligation_id']);
    }

    public function test_cn45_counting_or_closed_shift_blocks_new_reservations_without_mutation(): void
    {
        $obligation = $this->obligation();
        $input = $this->payoutIntentInput($obligation);
        foreach (['COUNTING' => 'SHIFT_COUNTING', 'CLOSED' => 'SHIFT_CLOSED'] as $state => $code) {
            DB::table('shifts')->where('id', $this->shift)->update(['status' => $state,
                'closed_by' => $state === 'CLOSED' ? $this->actor->id : null,
                'closed_at' => $state === 'CLOSED' ? app(Clock::class)->now()->format('Y-m-d H:i:s.u') : null]);
            $before = $this->rowDigests();
            $this->domain($code, fn () => app(PreviewRefundPayoutIntent::class)->handle($this->actor, $input));
            $this->assertSame($before, $this->rowDigests());
        }
    }

    public function test_cn45_counting_cash_session_and_later_empty_cash_session_cannot_reserve_money(): void
    {
        $obligation = $this->obligation();
        DB::table('cash_sessions')->where('id', $this->checkoutSession->id)->update(['state' => 'COUNTING']);
        $before = $this->rowDigests();
        $this->domain('CASH_SESSION_COUNTING', fn () => app(PreviewRefundPayoutIntent::class)->handle($this->actor, $this->payoutIntentInput($obligation)));
        $this->assertSame($before, $this->rowDigests());
        DB::table('cash_sessions')->where('id', $this->checkoutSession->id)->update(['state' => 'OPEN']);
        $this->closeOriginAndOpenNextCashFixture();
        $before = $this->rowDigests();
        $this->domain('REFUND_CASH_INSUFFICIENT', fn () => app(PreviewRefundPayoutIntent::class)->handle($this->actor, $this->payoutIntentInput($obligation)));
        $this->assertSame($before, $this->rowDigests());
        $this->assertSame(['0', '125000', '0'], [$obligation->fresh()->paid_amount, $obligation->fresh()->remaining_amount, $obligation->fresh()->reserved_amount]);
    }

    public function test_cn53_cash_is_posted_in_the_delivery_shift_while_debt_stays_in_approval_shift_and_revenue_in_return_shift(): void
    {
        $obligation = $this->obligation();
        $approvalShift = $this->shift;
        $approvalPeriod = $this->checkoutSession->business_period_id;
        $entry = ReceivableEntry::query()->where('entry_type', 'RETURN_DEBT_CANCEL')->sole();
        $this->assertSame([$approvalShift, $approvalPeriod], [$entry->shift_id, $entry->business_period_id]);
        $sources = $this->rowDigests(['sales', 'sale_items', 'sale_returns', 'sale_return_lines', 'return_financial_resolutions',
            'receivable_entries', 'customer_site_accounts', 'stock_events', 'stock_movements', 'stock_balances']);
        $this->closeOriginAndOpenNextCashFixture();
        $funding = $this->confirmedSource('125000', 'refund-delivery-funding');
        app(FundCashSession::class)->handle($this->actor, 'refund-delivery-fund-session', $this->fundInput($this->checkoutSession, $funding));
        $intent = $this->createIntent($obligation, '125000');
        $result = app(PostRefundPayout::class)->handle($this->actor, 'refund-next-shift-post', $this->confirmationInput($intent, '125000'));
        $event = CashEvent::query()->findOrFail($result['cash_event_id']);
        $this->assertNotSame($approvalShift, $this->shift);
        $this->assertSame([$this->shift, $this->checkoutSession->business_period_id, $this->checkoutSession->id],
            [$event->shift_id, $event->business_period_id, $event->cash_session_id]);
        $this->assertSame('SETTLED', $obligation->fresh()->status);
        $this->assertSame($sources, $this->rowDigests(array_keys($sources)));
        $this->assertLedgersReconcile();
    }
}
