<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Refunds;

use App\Models\CashSession;
use App\Models\PaymentReceipt;
use App\Models\ReceivableEntry;
use App\Models\RefundObligation;
use App\Models\RefundPayout;
use App\Models\ReturnFinancialResolution;
use App\Models\Sale;
use App\Modules\Payments\Refunds\Actions\ApproveReturnResolution;
use App\Modules\Payments\Refunds\Actions\PostRefundPayout;
use App\Modules\Payments\Refunds\Actions\PreviewReturnResolution;
use App\Modules\Sales\Actions\VoidSale;
use App\Modules\Sales\Services\SaleCorrectionState;
use App\Support\Errors\DomainError;
use PHPUnit\Framework\Attributes\DataProvider;

/** Acceptance decisions use real opening, checkout, stock receipt and financial commands. */
/** Manual-approval cases import historical LEGACY_MANUAL_SPLIT checkpoints; new returns use DEBT_FIRST. */
final class AcceptanceDecisionsTest extends RefundsCommandTestCase
{
    /** @return iterable<string,array{string,string,string,string,string}> */
    public static function wholeReturnCases(): iterable
    {
        yield 'CN34 all credit' => ['0', '0', '0', '400000', '0'];
        yield 'CN35 fully paid with unrelated debt' => ['300000', '400000', '400000', '0', '300000'];
        yield 'CN36 paid and credit' => ['1000000', '250000', '250000', '150000', '1000000'];
        yield 'CN46 checkout also collected old debt' => ['1000000', '700000', '400000', '0', '700000'];
    }

    #[DataProvider('wholeReturnCases')]
    public function test_whole_return_preserves_unrelated_debt_and_checkout_collection(string $openingDebt, string $tendered,
        string $refund, string $cancel, string $expectedDebt): void
    {
        $this->prepareCheckout($openingDebt);
        $sale = Sale::query()->findOrFail($this->checkout($tendered)['document_id']);
        $resolution = $this->receiveHistoricalManualSplitReturn($sale, '*');
        $cashBefore = $this->rowDigests(['cash_sessions', 'cash_events']);
        $stockBefore = $this->rowDigests(['sale_returns', 'sale_return_lines', 'stock_events', 'stock_movements', 'stock_balances']);
        $account = $this->account();
        $accountVersion = $account->version;
        $result = $this->approveReturn($this->returnApprovalInput($resolution, $refund, $cancel, $refund, $cancel));
        $this->assertSame($expectedDebt, $account->fresh()->balance);
        $this->assertSame($accountVersion + ($cancel === '0' ? 0 : 1), $account->fresh()->version);
        $this->assertSame($cashBefore, $this->rowDigests(array_keys($cashBefore)));
        $this->assertSame($stockBefore, $this->rowDigests(array_keys($stockBefore)));
        $this->assertSame($cancel === '0' ? 0 : 1, ReceivableEntry::query()->where('entry_type', 'RETURN_DEBT_CANCEL')->count());
        $this->assertSame($refund === '0' ? 0 : 1, RefundObligation::query()->count());
        $this->assertSame(0, RefundPayout::query()->count());
        if ($refund === '0') {
            $this->assertSame('SETTLED', $result['status']);
            $this->assertNull($result['refund_obligation_id']);
        } else {
            $obligation = RefundObligation::query()->findOrFail($result['refund_obligation_id']);
            $this->assertSame([$refund, '0', $refund, '0'], [$obligation->approved_amount, $obligation->paid_amount,
                $obligation->remaining_amount, $obligation->reserved_amount]);
        }
        $this->assertLedgersReconcile();
    }

    public function test_cn40_and_cn58_require_exact_confirmed_split_for_a_partial_return(): void
    {
        $this->prepareCheckout();
        $resolution = $this->receiveHistoricalManualSplitReturn(Sale::query()->findOrFail($this->checkout()['document_id']), '2.5');
        $input = $this->returnApprovalInput($resolution, '60000', '40000');
        $before = $this->rowDigests();
        $forged = [...$input, 'refund_amount' => '50000', 'debt_cancel_amount' => '50000'];
        try {
            app(PreviewReturnResolution::class)->handle($this->actor, $forged);
            $this->fail('An equal total cannot replace the two confirmed amounts.');
        } catch (DomainError $error) {
            $this->assertSame('RETURN_CONFIRMED_SPLIT_MISMATCH', $error->errorCode);
            $this->assertSame(422, $error->httpStatus);
        }
        $this->assertSame($before, $this->rowDigests());
        $this->assertSame('PENDING_REVIEW', $resolution->fresh()->status);
        $preview = app(PreviewReturnResolution::class)->handle($this->actor, $input);
        $result = app(ApproveReturnResolution::class)->handle($this->actor, 'acceptance-partial-approve', [...$input, 'preview_token' => $preview['preview_token']]);
        $this->assertSame(['60000', '40000'], [$result['refund_amount'], $result['debt_cancel_amount']]);
        $this->assertSame('1110000', $this->account()->balance);
        $after = $this->rowDigests();
        $this->assertRefundResult($result, app(ApproveReturnResolution::class)->handle($this->actor, 'acceptance-partial-approve', [...$input, 'preview_token' => $preview['preview_token']]));
        $this->assertSame($after, $this->rowDigests());
        $this->assertLedgersReconcile();
    }

    public function test_cash_void_registers_a_real_decision_and_full_payment_settles_only_the_approved_obligation(): void
    {
        $this->prepareCheckout();
        $sale = Sale::query()->findOrFail($this->checkout()['document_id']);
        $input = ['site_id' => $this->site->id, 'expected_shift_id' => $this->shift,
            'reason' => 'Đơn ghi nhầm, toàn bộ hàng chưa giao.', 'confirmed_not_delivered' => true,
            'source_fingerprint' => app(SaleCorrectionState::class)->read($sale)['source_fingerprint']];
        $void = app(VoidSale::class)->handle($this->actor, $sale->id, 'acceptance-void', $input);
        $resolution = ReturnFinancialResolution::query()->findOrFail($void['financial_resolution_id']);
        $this->assertSame(['VOID', '400000', 'PENDING_REVIEW'], [$resolution->source_kind, $resolution->return_value, $resolution->status]);
        $sourceBefore = $this->rowDigests(['sales', 'sale_items', 'sale_corrections', 'sale_correction_lines', 'stock_events', 'stock_movements', 'stock_balances']);
        $approved = $this->approveReturn($this->returnApprovalInput($resolution, '250000', '150000'));
        $obligation = RefundObligation::query()->findOrFail($approved['refund_obligation_id']);
        $intent = $this->createIntent($obligation, '250000');
        $this->assertSame('250000', CashSession::query()->findOrFail($this->checkoutSession->id)->posted_balance);
        $paid = app(PostRefundPayout::class)->handle($this->actor, 'acceptance-void-payout', $this->confirmationInput($intent, '250000'));
        $this->assertSame('250000', $paid['amount']);
        $this->assertSame(['250000', '0', '0', 'SETTLED'], [$obligation->fresh()->paid_amount, $obligation->fresh()->remaining_amount,
            $obligation->fresh()->reserved_amount, $obligation->fresh()->status]);
        $this->assertSame('0', CashSession::query()->findOrFail($this->checkoutSession->id)->posted_balance);
        $this->assertSame('1000000', $this->account()->balance);
        $this->assertSame($sourceBefore, $this->rowDigests(array_keys($sourceBefore)));
        $this->assertSame(1, RefundPayout::query()->count());
        $this->assertLedgersReconcile();
    }

    public function test_cn37_admin_can_prove_later_payment_without_automatically_allocating_the_collection_to_the_sale(): void
    {
        $this->prepareCheckout();
        $sale = Sale::query()->findOrFail($this->checkout()['document_id']);
        $collection = $this->collect('100000', 'acceptance-later-collection');
        $resolution = $this->receiveHistoricalManualSplitReturn($sale, '*');
        $input = [...$this->returnApprovalInput($resolution, '350000', '50000', '350000', '50000'),
            'evidence_receipt_ids' => [$collection['receipt_id']],
            'evidence_note' => 'Admin đối chiếu phiếu thu sau mua và sổ khách, xác nhận riêng đơn này đã trả350000 còn50000.'];
        $receipt = PaymentReceipt::query()->findOrFail($collection['receipt_id']);
        $unchanged = $this->rowDigests(['cash_sessions', 'cash_events', 'payment_receipts', 'receipt_components']);
        $result = $this->approveReturn($input);
        $this->assertSame(['350000', '50000'], [$result['refund_amount'], $result['debt_cancel_amount']]);
        $this->assertSame('1000000', $this->account()->balance);
        $this->assertSame('100000', $receipt->fresh()->retained_amount);
        $this->assertSame($unchanged, $this->rowDigests(array_keys($unchanged)));
        $this->assertLedgersReconcile();
    }

    public function test_cn39_insufficient_current_debt_never_changes_the_confirmed_split_or_reduces_another_debt(): void
    {
        $this->prepareCheckout('0');
        $sale = Sale::query()->findOrFail($this->checkout()['document_id']);
        $this->collect('50000', 'acceptance-reduce-current-debt');
        $resolution = $this->receiveHistoricalManualSplitReturn($sale, '*');
        $before = $this->rowDigests();
        $this->domain('RETURN_DEBT_CONFLICT', fn () => app(PreviewReturnResolution::class)->handle($this->actor,
            $this->returnApprovalInput($resolution, '250000', '150000')));
        $this->assertSame($before, $this->rowDigests());
        $this->assertSame('PENDING_REVIEW', $resolution->fresh()->status);
        $this->assertSame('100000', $this->account()->balance);
        $this->assertSame(0, RefundObligation::query()->count());
        $this->assertSame(0, ReceivableEntry::query()->where('entry_type', 'RETURN_DEBT_CANCEL')->count());
    }
}
