<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Refunds;

use App\Models\PaymentReceipt;
use App\Models\RefundObligation;
use App\Models\RefundPayout;
use App\Models\RefundPayoutIntent;
use App\Models\Sale;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\Corrections\Actions\RejectSettlementCorrection;
use App\Modules\Payments\Refunds\Actions\PostRefundPayout;
use App\Modules\Payments\Refunds\Data\RefundCommandResult;
use App\Modules\Payments\Refunds\Queries\RefundReconciliation;
use App\Modules\Payments\Refunds\Services\RefundObligationState;
use App\Modules\Sales\Actions\PostSale;
use App\Support\Errors\DomainError;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/** Manual-approval cases import historical LEGACY_MANUAL_SPLIT checkpoints; new returns use DEBT_FIRST. */
final class SourceIntegrityTest extends RefundsCommandTestCase
{
    #[DataProvider('corruptions')]
    public function test_mutated_command_or_historical_cash_prefix_fails_reader_and_readonly_reconciliation(string $corruption): void
    {
        [$obligation, $intent, $payout] = $this->paidCorrection();
        $claimId = $corruption === 'CREATE_PAYLOAD' || $corruption === 'CREATE_HASH' ? $intent->create_request_result_id : $payout->request_result_id;
        if ($corruption === 'CASH_PREFIX') {
            DB::table('refund_payouts')->where('id', $payout->id)->update(['cash_balance_before' => '500001', 'cash_balance_after' => '440001']);
        } elseif ($corruption === 'CASH_VERSION_PREFIX') {
            DB::table('refund_payouts')->where('id', $payout->id)->update(['cash_version_before' => $payout->cash_version_before + 1,
                'cash_version_after' => $payout->cash_version_after + 1]);
        } elseif ($corruption === 'CREATE_HASH') {
            DB::table('request_results')->where('id', $claimId)->update(['payload_hash' => str_repeat('a', 64)]);
        } else {
            $request = DB::table('request_results')->where('id', $claimId)->first();
            $result = json_decode($request->result_payload, true, flags: JSON_THROW_ON_ERROR);
            if ($corruption === 'CREATE_PAYLOAD') {
                $result['status'] = 'POSTED';
            } elseif ($corruption === 'POST_PAYLOAD') {
                $result['amount'] = '60001';
            } else {
                $result['cash_balance'] = '440000';
            }
            DB::table('request_results')->where('id', $claimId)->update(['result_payload' => json_encode($result, JSON_THROW_ON_ERROR)]);
        }
        $before = $this->rowDigests();
        try {
            app(ReadSnapshot::class)->run(fn () => app(RefundObligationState::class)->read($obligation->id));
            $this->fail('Corrupt source history was accepted.');
        } catch (DomainError $error) {
            $this->assertSame(409, $error->httpStatus);
        }
        $result = app(RefundReconciliation::class)->reconcile();
        $this->assertFalse($result['ok']);
        $this->assertNotEmpty($result['mismatches']);
        $this->assertSame($before, $this->rowDigests());
        $this->artisan('crm:reconcile-refunds')->assertFailed();
        $this->assertSame($before, $this->rowDigests());
    }

    public static function corruptions(): iterable
    {
        yield 'CREATE immutable historical result' => ['CREATE_PAYLOAD'];
        yield 'CREATE request payload hash' => ['CREATE_HASH'];
        yield 'POST actual result amount' => ['POST_PAYLOAD'];
        yield 'POST extra aggregate payload' => ['POST_EXTRA_CASH'];
        yield 'both cash balances shifted with unchanged delta' => ['CASH_PREFIX'];
        yield 'both cash versions shifted with unchanged increment' => ['CASH_VERSION_PREFIX'];
    }

    public function test_verified_terminal_alias_keeps_creation_hash_and_financial_progression_unchanged(): void
    {
        [$obligation, $intent] = $this->paidCorrection();
        $input = [...$this->confirmationInput($intent, '60000', true), 'expected_version' => 1];
        $state = app(ReadSnapshot::class)->run(fn () => app(RefundObligationState::class)->read($obligation->id));
        $money = $this->rowDigests(['refund_obligations', 'refund_payout_intents', 'refund_payouts', 'cash_events', 'cash_sessions']);
        app(PostRefundPayout::class)->handle($this->actor, 'proof-new-key-alias', $input);
        $after = app(ReadSnapshot::class)->run(fn () => app(RefundObligationState::class)->read($obligation->id));
        $this->assertSame($state->fingerprint, $after->fingerprint);
        $this->assertSame($state->creation, $after->creation);
        $this->assertSame($money, $this->rowDigests(array_keys($money)));
        $this->assertTrue(app(RefundReconciliation::class)->reconcile()['ok']);
        $alias = DB::table('request_results')->where('operation', RefundCommandResult::POST)->where('request_key', 'proof-new-key-alias')->first();
        DB::table('request_results')->where('id', $alias->id)->update(['payload_hash' => str_repeat('b', 64)]);
        $this->assertFalse(app(RefundReconciliation::class)->reconcile()['ok']);
    }

    public function test_create_then_reject_correction_preserves_previously_paid_obligation_and_cash_history(): void
    {
        $receipt = $this->prepareCorrectionReceipt(correctDebt: '100000');
        $customer = $this->createCorrection($this->correctionCustomerInput($receipt, '200000'), 'proof-before-paid-customer');
        $this->approveCorrection($customer, 'proof-before-paid-customer-approve');
        $amount = $this->createCorrection($this->correctionAmountInput($receipt, '350000'), 'proof-before-paid-amount');
        $this->approveCorrection($amount, 'proof-before-paid-amount-approve');
        $obligation = RefundObligation::query()->sole();
        $intent = $this->createIntent($obligation);
        app(PostRefundPayout::class)->handle($this->actor, 'proof-before-later-correction-paid', $this->confirmationInput($intent, '60000', true));
        $before = $this->effectiveReceipt($receipt);
        $money = $this->rowDigests(['refund_obligations', 'refund_payout_intents', 'refund_payouts', 'cash_events', 'cash_sessions',
            'receivable_entries', 'customer_site_accounts', 'settlement_correction_roots', 'settlement_correction_segments',
            'settlement_correction_account_effects', 'settlement_correction_postings', 'correction_refund_sources']);
        $source = $this->createCorrection($this->correctionAmountInput($receipt, '350000'), 'proof-after-paid-create');
        $this->assertSame('PENDING_APPROVAL', $source->status);
        $this->assertSame($money, $this->rowDigests(array_keys($money)));
        app(RejectSettlementCorrection::class)->handle($this->actor, 'proof-after-paid-reject', [
            'schema' => 1, 'correction_id' => $source->id, 'expected_version' => 1,
            'reason' => 'Xác minh số tiền gốc đúng; từ chối yêu cầu sau khi đã giao một phần tiền hoàn.',
        ]);
        $after = $this->effectiveReceipt($receipt);
        $this->assertSame('REJECTED', $source->fresh()->status);
        $this->assertSame($before->manifest(), $after->manifest());
        $this->assertSame($before->currentObligations, $after->currentObligations);
        $this->assertSame($money, $this->rowDigests(array_keys($money)));
        $this->assertSame(['60000', '40000', '0', 3], [$obligation->fresh()->paid_amount, $obligation->fresh()->remaining_amount,
            $obligation->fresh()->reserved_amount, $obligation->fresh()->version]);
        $this->assertLedgersReconcile();
    }

    #[DataProvider('linkedProgress')]
    public function test_checkout_correction_requires_linked_reconciliation_after_return_debt_cancel_reserved_or_paid(string $progress): void
    {
        $this->prepareCheckout();
        $posted = $this->checkout();
        $sale = Sale::query()->findOrFail($posted['document_id']);
        $resolution = $this->receiveHistoricalManualSplitReturn($sale);
        $approval = $progress === 'CANCEL_DEBT' ? $this->returnApprovalInput($resolution)
            : $this->returnApprovalInput($resolution, '200000', '0');
        $result = $this->approveReturn($approval);
        if ($progress !== 'CANCEL_DEBT') {
            $intent = $this->createIntent(RefundObligation::query()->findOrFail($result['refund_obligation_id']));
            if ($progress === 'PAID') {
                app(PostRefundPayout::class)->handle($this->actor, 'proof-linked-paid', $this->confirmationInput($intent));
            }
        }
        $before = $this->rowDigests();
        try {
            $this->createCorrection($this->correctionAmountInput(PaymentReceipt::query()->findOrFail($posted['receipt_id']), '300000'));
            $this->fail('A paid/reserved/debt-cancelled return cannot be silently rebased.');
        } catch (DomainError $error) {
            $this->assertSame('REFUND_LINKED_RECONCILIATION_REQUIRED', $error->errorCode);
        }
        $this->assertSame($before, $this->rowDigests());
    }

    public static function linkedProgress(): iterable
    {
        yield 'C already applied' => ['CANCEL_DEBT'];
        yield 'intent awaiting physical confirmation' => ['RESERVED'];
        yield 'actual cash already handed over' => ['PAID'];
    }

    /** @return array{RefundObligation,RefundPayoutIntent,RefundPayout} */
    private function paidCorrection(): array
    {
        $this->prepareCheckout();
        $sale = app(PostSale::class)->handle($this->actor, 'proof-retail-sale', $this->confirmCheckout($this->checkoutInput('400000', 'RETAIL')));
        $receipt = PaymentReceipt::query()->findOrFail($sale['receipt_id']);
        $correction = $this->createCorrection([...$this->correctionAmountInput($receipt, '500000'), 'recipient_reference' => 'Khách kiểm chứng01']);
        $this->approveCorrection($correction);
        $obligation = RefundObligation::query()->sole();
        $intent = $this->createIntent($obligation);
        $result = app(PostRefundPayout::class)->handle($this->actor, 'proof-partial-post', $this->confirmationInput($intent, '60000', true));

        return [$obligation->fresh(), $intent->fresh(), RefundPayout::query()->findOrFail($result['document_id'])];
    }
}
