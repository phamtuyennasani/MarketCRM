<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Corrections;

use App\Models\CashSession;
use App\Models\PaymentReceipt;
use App\Models\RefundObligation;
use App\Modules\Payments\Corrections\Actions\ApproveSettlementCorrection;
use App\Modules\Payments\Corrections\Actions\PreviewCorrectionApproval;
use App\Modules\Payments\Corrections\Actions\PreviewSettlementCorrection;
use App\Modules\Payments\Corrections\Actions\RejectSettlementCorrection;
use App\Modules\Sales\Actions\PostSale;
use App\Support\Errors\DomainError;
use Illuminate\Support\Facades\DB;

final class DecisionTest extends CorrectionsCommandTestCase
{
    public function test_approval_of_a_request_from_an_old_shift_posts_debt_in_the_new_shift_without_rewriting_either_cash_projection(): void
    {
        $receipt = $this->prepareCorrectionReceipt();
        $source = $this->createCorrection($this->correctionAmountInput($receipt));
        $oldCashId = $this->checkoutSession->id;
        $oldShiftId = $this->shift;
        $this->closeOriginAndOpenNextCashFixture();
        $cashBefore = $this->rowDigests(['cash_sessions', 'cash_events']);
        $this->approveCorrection($source);
        $source->refresh();
        $this->assertSame($oldShiftId, $source->expected_shift_id, 'Request scope is immutable; approval has its own current posting scope.');
        $this->assertSame($this->shift, $source->posting_shift_id);
        $this->assertFalse($source->cash_projection_applied);
        $this->assertSame('-100000', $source->retained_delta);
        $this->assertSame($cashBefore, $this->rowDigests(array_keys($cashBefore)));
        $this->assertSame('300000', CashSession::query()->whereKey($oldCashId)->firstOrFail()->posted_balance);
        $this->assertSame('0', CashSession::query()->whereKey($this->checkoutSession->id)->firstOrFail()->posted_balance);
        $this->assertSame('800000', $this->account()->balance);
        $entry = DB::table('receivable_entries')->where('settlement_correction_id', $source->id)->sole();
        $this->assertSame($this->shift, $entry->shift_id);
        $this->assertSame($source->posting_period_id, $entry->business_period_id);
        $this->assertSame('200000', $this->effectiveReceipt($receipt)->body['money']['retained']);
        $this->assertLedgersReconcile();
    }

    public function test_account_changes_after_approval_preview_require_explicit_new_review_before_recalculation(): void
    {
        $receipt = $this->prepareCorrectionReceipt();
        $source = $this->createCorrection($this->correctionAmountInput($receipt));
        $confirmed = $this->confirmCorrectionApproval($source);
        $this->collect('100000', 'intervening-collection');
        $before = $this->rowDigests();
        try {
            app(ApproveSettlementCorrection::class)->handle($this->actor, 'stale-approval', $confirmed);
            $this->fail('Old current-account confirmation must not silently change.');
        } catch (DomainError $error) {
            $this->assertSame('CORRECTION_PREVIEW_STALE', $error->errorCode);
        }
        $this->assertSame($before, $this->rowDigests());
        $this->assertSame('PENDING_APPROVAL', $source->refresh()->status);
        $fresh = $this->confirmCorrectionApproval($source);
        app(ApproveSettlementCorrection::class)->handle($this->actor, 'stale-approval', $fresh);
        $this->assertSame('700000', $this->account()->balance);
        $this->assertLedgersReconcile();
    }

    public function test_only_one_pending_request_can_extend_a_source_revision_and_another_stale_request_can_be_rejected(): void
    {
        $receipt = $this->prepareCorrectionReceipt();
        $one = $this->createCorrection($this->correctionAmountInput($receipt, '200000'), 'pending-one');
        $two = $this->createCorrection($this->correctionAmountInput($receipt, '250000'), 'pending-two');
        $this->approveCorrection($one);
        $before = $this->rowDigests();
        try {
            app(PreviewCorrectionApproval::class)->handle($this->actor, $this->approvalInput($two));
            $this->fail('A pending request must not automatically move to a new base revision.');
        } catch (DomainError $error) {
            $this->assertSame('CORRECTION_SOURCE_VERSION_CONFLICT', $error->errorCode);
        }
        $this->assertSame($before, $this->rowDigests());
        app(RejectSettlementCorrection::class)->handle($this->actor, 'reject-stale-pending', [
            'schema' => 1, 'correction_id' => $two->id, 'expected_version' => 1, 'reason' => 'Nguồn đã được sửa bằng yêu cầu trước.',
        ]);
        $this->assertSame('REJECTED', $two->refresh()->status);
        $this->assertSame(2, $this->effectiveReceipt($receipt)->body['source_version']);
        $this->assertLedgersReconcile();
    }

    public function test_checkout_amount_correction_preserves_sale_stock_and_original_checkout_snapshot(): void
    {
        $this->prepareCheckout();
        $sale = $this->checkout();
        $receipt = PaymentReceipt::query()->whereKey($sale['receipt_id'])->firstOrFail();
        $original = $this->rowDigests(['sales', 'sale_groups', 'sale_items', 'sale_settlement_snapshots', 'payment_receipts',
            'receipt_components', 'stock_events', 'stock_movements', 'cash_events']);
        $source = $this->createCorrection($this->correctionAmountInput($receipt, '200000'));
        $this->approveCorrection($source);
        $this->assertSame($original, $this->rowDigests(array_keys($original)));
        $this->assertSame('1200000', $this->account()->balance);
        $state = $this->effectiveReceipt($receipt);
        $this->assertSame('200000', $state->body['money']['paid']);
        $this->assertSame('200000', $state->body['money']['credit']);
        $this->assertSame('50000', DB::table('receivable_entries')->where('settlement_correction_id', $source->id)->sole()->signed_amount);
        $this->assertLedgersReconcile();
    }

    public function test_checkout_cannot_reverse_debt_that_has_already_been_collected_or_attach_unverified_evidence_ids(): void
    {
        $this->prepareCheckout();
        $sale = $this->checkout();
        $receipt = PaymentReceipt::query()->whereKey($sale['receipt_id'])->firstOrFail();
        $this->collect('1150000', 'collect-all-after-checkout');
        $before = $this->rowDigests();
        try {
            app(PreviewSettlementCorrection::class)->handle($this->actor, $this->correctionAmountInput($receipt, '400000'));
            $this->fail('No silent negative debt or arbitrary invoice/refund classification.');
        } catch (DomainError $error) {
            $this->assertSame('CORRECTION_DEBT_CONFLICT', $error->errorCode);
        }
        $input = $this->correctionAmountInput($receipt, '200000');
        $input['evidence_refs'] = [$this->actor->id];
        try {
            app(PreviewSettlementCorrection::class)->handle($this->actor, $input);
            $this->fail('A valid UUID does not prove an uploaded financial evidence file.');
        } catch (DomainError $error) {
            $this->assertSame('CORRECTION_EVIDENCE_NOT_SUPPORTED', $error->errorCode);
        }
        $this->assertSame($before, $this->rowDigests());
    }

    public function test_anonymous_retail_excess_has_a_named_refund_obligation_without_creating_customer_debt_or_payout(): void
    {
        $this->prepareCheckout();
        $sale = app(PostSale::class)->handle($this->actor, 'retail-sale', $this->confirmCheckout($this->checkoutInput('400000', 'RETAIL')));
        $receipt = PaymentReceipt::query()->whereKey($sale['receipt_id'])->firstOrFail();
        $accounts = $this->rowDigests(['customer_site_accounts', 'receivable_entries']);
        $input = [...$this->correctionAmountInput($receipt, '500000'), 'recipient_reference' => 'Người mua lẻ, số đối chiếu 01'];
        $source = $this->createCorrection($input);
        $this->approveCorrection($source);
        $obligation = RefundObligation::query()->sole();
        $this->assertNull($obligation->customer_id);
        $this->assertSame('Người mua lẻ, số đối chiếu 01', $obligation->recipient_reference);
        $this->assertSame('100000', $obligation->remaining_amount);
        $this->assertSame('0', $obligation->paid_amount);
        $this->assertSame($accounts, $this->rowDigests(array_keys($accounts)));
        $this->assertSame('500000', CashSession::query()->whereKey($this->checkoutSession->id)->firstOrFail()->posted_balance);
        $this->assertLedgersReconcile();
    }
}
