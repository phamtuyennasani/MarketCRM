<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\CashClose;

use App\Models\PaymentReceipt;
use App\Models\RefundObligation;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\Actions\CollectDebt;
use App\Modules\Payments\CashClose\Actions\SaveCashCount;
use App\Modules\Payments\CashClose\Actions\SubmitCashCount;
use App\Modules\Payments\CashClose\Services\CashCountState;
use App\Modules\Sales\Actions\PostSale;
use App\Support\Errors\DomainError;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

final class CountSafetyTest extends CashCloseCommandTestCase
{
    public function test_unknown_refund_blocks_begin_before_cutoff_with_total_rollback(): void
    {
        $obligation = $this->approvedObligation();
        $this->createIntent($obligation);
        $before = $this->rowDigests();
        try {
            $this->beginCashCount();
            $this->fail('An unresolved physical payout was counted.');
        } catch (DomainError $error) {
            $this->assertSame('CASH_COUNT_PENDING_OUTGOING', $error->errorCode);
        }
        $this->assertSame($before, $this->rowDigests());
        $this->assertSame('OPEN', $this->checkoutSession->fresh()->state);
    }

    public function test_approved_unpaid_obligation_without_physical_intent_does_not_reduce_expected_or_block_counting(): void
    {
        $obligation = $this->approvedObligation();
        $cash = $this->checkoutSession->fresh();
        $count = $this->beginCashCount();
        $this->assertSame($cash->posted_balance, $count->expected_amount);
        $this->assertSame('0', $obligation->paid_amount);
        $this->assertSame('100000', $obligation->remaining_amount);
        $this->assertSame('0', $obligation->reserved_amount);
    }

    public function test_prepared_collection_cannot_post_after_counting_or_change_any_cutoff_rows(): void
    {
        $this->prepareCheckout();
        $input = $this->confirmCollection($this->collectionInput('100000'));
        $this->beginCashCount();
        $before = $this->rowDigests();
        try {
            app(CollectDebt::class)->handle($this->actor, 'collection-after-counting', $input);
            $this->fail('Money was posted while counting.');
        } catch (DomainError $error) {
            $this->assertSame('SHIFT_COUNTING', $error->errorCode);
        }
        $this->assertSame($before, $this->rowDigests());
    }

    public function test_nonzero_difference_cannot_submit_without_reason_and_later_correction_requires_return_to_draft(): void
    {
        $this->prepareCheckout();
        $count = $this->beginCashCount();
        app(SaveCashCount::class)->handle($this->actor, 'no-reason-save', ['cash_count_id' => $count->id, 'expected_version' => 1, 'counted_amount' => '1']);
        $before = $this->rowDigests();
        try {
            app(SubmitCashCount::class)->handle($this->actor, 'no-reason-submit', ['cash_count_id' => $count->id, 'expected_version' => 2]);
            $this->fail('An unexplained variance was submitted.');
        } catch (DomainError $error) {
            $this->assertSame('CASH_COUNT_VARIANCE_REASON_REQUIRED', $error->errorCode);
        }
        $this->assertSame($before, $this->rowDigests());
    }

    #[DataProvider('corruptions')]
    public function test_cutoff_claim_and_approval_mutations_fail_strict_reader_without_writes(string $kind): void
    {
        $this->prepareCheckout();
        $count = $this->approveCashCount($this->beginCashCount());
        if ($kind === 'EXPECTED') {
            DB::table('cash_counts')->where('id', $count->id)->update(['expected_amount' => '1', 'difference_amount' => '-1']);
        } elseif ($kind === 'FINGERPRINT') {
            DB::table('cash_counts')->where('id', $count->id)->update(['cutoff_fingerprint' => str_repeat('a', 64)]);
        } elseif ($kind === 'APPROVAL') {
            DB::table('cash_counts')->where('id', $count->id)->update(['approved_fingerprint' => str_repeat('a', 64)]);
        } else {
            DB::table('request_results')->where('id', $count->begin_request_result_id)->update(['payload_hash' => str_repeat('a', 64)]);
        }
        $before = $this->rowDigests();
        try {
            app(ReadSnapshot::class)->run(fn () => app(CashCountState::class)->read($count));
            $this->fail('Mutated cutoff or command was accepted.');
        } catch (DomainError $error) {
            $this->assertSame(409, $error->httpStatus);
        }
        $this->assertSame($before, $this->rowDigests());
    }

    public static function corruptions(): iterable
    {
        yield 'expected and arithmetic difference together' => ['EXPECTED'];
        yield 'cutoff fingerprint' => ['FINGERPRINT'];
        yield 'approval fingerprint' => ['APPROVAL'];
        yield 'original command payload hash' => ['CLAIM'];
    }

    private function approvedObligation(): RefundObligation
    {
        $this->prepareCheckout();
        $sale = app(PostSale::class)->handle($this->actor, 'count-obligation-sale', $this->confirmCheckout($this->checkoutInput('400000', 'RETAIL')));
        $receipt = PaymentReceipt::query()->findOrFail($sale['receipt_id']);
        $correction = $this->createCorrection([...$this->correctionAmountInput($receipt, '500000'), 'recipient_reference' => 'Khách kiểm chứng kiểm đếm']);
        $this->approveCorrection($correction);

        return RefundObligation::query()->sole();
    }
}
