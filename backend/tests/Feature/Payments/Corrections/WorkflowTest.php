<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Corrections;

use App\Models\CashSession;
use App\Models\CustomerSiteAccount;
use App\Models\RefundObligation;
use App\Models\SettlementCorrection;
use App\Modules\Payments\Corrections\Actions\ApproveSettlementCorrection;
use App\Modules\Payments\Corrections\Actions\CreateSettlementCorrection;
use App\Modules\Payments\Corrections\Actions\PreviewSettlementCorrection;
use App\Modules\Payments\Corrections\Actions\RejectSettlementCorrection;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

final class WorkflowTest extends CorrectionsCommandTestCase
{
    public function test_request_and_rejection_are_workflow_only_and_create_replay_keeps_its_original_pending_result(): void
    {
        $receipt = $this->prepareCorrectionReceipt();
        $input = $this->correctionAmountInput($receipt);
        $all = $this->rowDigests();
        $preview = app(PreviewSettlementCorrection::class)->handle($this->actor, $input);
        $this->assertSame($all, $this->rowDigests(), 'Preview must not materialize root or change any table.');
        $moneyTables = ['customer_site_accounts', 'receivable_entries', 'cash_sessions', 'cash_events', 'sales', 'stock_events',
            'stock_movements', 'payment_receipts', 'receipt_components', 'sale_settlement_snapshots'];
        $money = $this->rowDigests($moneyTables);
        $confirmed = [...$input, 'preview_token' => $preview['preview_token']];
        $created = app(CreateSettlementCorrection::class)->handle($this->actor, 'workflow-create', $confirmed);
        $this->assertSame('PENDING_APPROVAL', $created['status']);
        $this->assertSame(1, $created['version']);
        $this->assertSame(1, $this->effectiveReceipt($receipt)->body['source_version']);
        $this->assertSame($money, $this->rowDigests($moneyTables));
        $reject = ['schema' => 1, 'correction_id' => $created['correction_id'], 'expected_version' => 1, 'reason' => 'Chứng cứ chưa đủ để duyệt sửa.'];
        $rejected = app(RejectSettlementCorrection::class)->handle($this->actor, 'workflow-reject', $reject);
        $this->assertSame('REJECTED', $rejected['status']);
        $this->assertSame(2, $rejected['version']);
        $this->assertSame($money, $this->rowDigests($moneyTables));
        $after = $this->rowDigests();
        config(['payments.enabled' => false]);
        $this->assertCommandResultSame($created, app(CreateSettlementCorrection::class)->handle($this->actor, 'workflow-create', $confirmed));
        $this->assertCommandResultSame($rejected, app(RejectSettlementCorrection::class)->handle($this->actor, 'workflow-reject', $reject));
        $this->assertSame($after, $this->rowDigests());
        $this->assertLedgersReconcile();
    }

    public function test_open_amount_approval_posts_only_the_net_debt_and_one_cash_projection_delta(): void
    {
        $receipt = $this->prepareCorrectionReceipt();
        $original = $this->rowDigests(['payment_receipts', 'receipt_components', 'cash_events', 'sales', 'stock_events', 'stock_movements']);
        $cash = CashSession::query()->whereKey($this->checkoutSession->id)->firstOrFail();
        $version = $cash->version;
        $sequence = $cash->last_sequence;
        $source = $this->createCorrection($this->correctionAmountInput($receipt, '200000'));
        $input = $this->confirmCorrectionApproval($source);
        $result = app(ApproveSettlementCorrection::class)->handle($this->actor, 'amount-approve', $input);
        $this->assertSame('POSTED', $result['status']);
        $this->assertSame('800000', $this->account()->balance);
        $cash->refresh();
        $this->assertSame('200000', $cash->posted_balance);
        $this->assertSame($version + 1, $cash->version);
        $this->assertSame($sequence, $cash->last_sequence);
        $this->assertSame($original, $this->rowDigests(array_keys($original)));
        $effective = $this->effectiveReceipt($receipt);
        $this->assertSame(2, $effective->body['source_version']);
        $this->assertSame('200000', $effective->body['money']['retained']);
        $this->assertSame('100000', DB::table('receivable_entries')->where('settlement_correction_id', $source->id)->sole()->signed_amount);
        $after = $this->rowDigests();
        config(['payments.enabled' => false]);
        $this->assertCommandResultSame($result, app(ApproveSettlementCorrection::class)->handle($this->actor, 'amount-approve', $input));
        $this->assertSame($after, $this->rowDigests());
        $this->assertLedgersReconcile();
    }

    public static function customerOracles(): iterable
    {
        yield 'CN31 all valid' => ['1000000', '700000', '0'];
        yield 'CN32 refund source remains unpaid' => ['100000', '0', '200000'];
        yield 'correct customer owes nothing' => ['0', '0', '300000'];
    }

    #[DataProvider('customerOracles')]
    public function test_customer_correction_uses_literal_cn31_cn32_balances_and_never_creates_a_cash_payout(string $correctDebt, string $expectedCorrect, string $refund): void
    {
        $receipt = $this->prepareCorrectionReceipt(correctDebt: $correctDebt);
        $cash = $this->rowDigests(['cash_sessions', 'cash_events', 'payment_receipts', 'receipt_components', 'sales', 'stock_events', 'stock_movements']);
        $source = $this->createCorrection($this->correctionCustomerInput($receipt));
        $this->approveCorrection($source);
        $this->assertSame('1000000', $this->account()->balance);
        $this->assertSame($expectedCorrect, CustomerSiteAccount::query()->where('customer_id', $this->correctCustomer?->id)->where('site_id', $this->site->id)->sole()->balance);
        $state = $this->effectiveReceipt($receipt);
        $this->assertSame('300000', $state->body['money']['retained']);
        $this->assertSame($refund, $state->body['money']['refund']);
        if ($refund === '0') {
            $this->assertSame(0, RefundObligation::query()->count());
        } else {
            $obligation = RefundObligation::query()->sole();
            $this->assertSame($refund, $obligation->approved_amount);
            $this->assertSame($refund, $obligation->remaining_amount);
            $this->assertSame('0', $obligation->paid_amount);
            $this->assertSame('0', $obligation->reserved_amount);
        }
        $this->assertSame($cash, $this->rowDigests(array_keys($cash)));
        $this->assertSame(1, SettlementCorrection::query()->where('status', 'POSTED')->count());
        $this->assertLedgersReconcile();
    }
}
