<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\CashClose;

use App\Models\CashHandover;
use App\Models\CashHandoverLine;
use App\Models\CashSession;
use App\Models\CashSource;
use App\Models\RefundObligation;
use App\Models\Sale;
use App\Modules\Cash\Actions\FundCashSession;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\Actions\CollectDebt;
use App\Modules\Payments\CashClose\Actions\CreateCashHandover;
use App\Modules\Payments\CashClose\Actions\ReceiveCashHandover;
use App\Modules\Payments\CashClose\Actions\SendCashHandover;
use App\Modules\Payments\CashClose\Services\CashHandoverState;
use App\Modules\Payments\Refunds\Actions\CancelPayoutIntent;
use App\Modules\Payments\Refunds\Actions\PostRefundPayout;
use App\Modules\Payments\Refunds\Actions\PreviewRefundPayoutIntent;
use App\Modules\Sales\Actions\PostSale;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Support\Clock\Clock;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Support\CashOpeningCommand;
use Tests\Unit\Shared\FrozenClock;

/** Business oracles use committed commands, including the paired stock/cash close. */
final class BusinessAcceptanceTest extends CashMovementCommandTestCase
{
    public function test_cn17_sale_and_collection_replay_after_actual_paired_close_and_token_expiry_without_second_money_or_debt(): void
    {
        $this->prepareCheckout();
        $saleInput = $this->confirmCheckout($this->checkoutInput());
        $sale = app(PostSale::class)->handle($this->actor, 'b17-cn17-sale', $saleInput);
        $collectionInput = $this->confirmCollection($this->collectionInput('100000'));
        $collection = app(CollectDebt::class)->handle($this->actor, 'b17-cn17-collection', $collectionInput);
        $count = $this->closeCashCount($this->beginCashCount());
        $this->assertSame(['POSTED', 'CLOSED', '350000'], [$count->status, $this->checkoutSession->fresh()->state, $count->counted_amount]);
        config(['payments.enabled' => false]);
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-06T10:00:00Z')));
        $before = $this->rowDigests();
        $this->assertRefundResult($sale, app(PostSale::class)->handle($this->actor, 'b17-cn17-sale', $saleInput));
        $this->assertRefundResult($collection, app(CollectDebt::class)->handle($this->actor, 'b17-cn17-collection', $collectionInput));
        $this->assertSame($before, $this->rowDigests());
        $this->assertLedgersReconcile();
    }

    public function test_cn47_cn48_cn49_literal_cash_count_and_handover_do_not_subtract_change_or_allocation_twice(): void
    {
        $this->frozen();
        $this->opening('10000000', 'b17-literal-debt');
        $this->activateFixture();
        $opening = $this->confirmedSource('500000', 'b17-literal-opening-source');
        $this->checkoutSession = $this->openCash('500000', [$opening->id], 'b17-literal-open');
        $this->shift = $this->checkoutSession->shift_id;
        $sale = app(PostSale::class)->handle($this->actor, 'b17-literal-sale',
            $this->confirmCheckout($this->checkoutInput('750000', 'RETAIL', '10', '50000')));
        $this->assertSame(['500000', '250000'], [$sale['retained_amount'], $sale['change_amount']]);
        $this->collect('8500000', 'b17-literal-collection');
        $resolution = $this->receiveHistoricalManualSplitReturn(Sale::query()->whereKey($sale['document_id'])->firstOrFail());
        $approved = $this->approveReturn([...$this->returnApprovalInput($resolution, '250000', '0', '500000', '0'),
            'recipient_reference' => 'Người mua lẻ giữ phiếu b17-literal-sale đã đối chiếu và xác nhận nhận hoàn.']);
        $obligation = RefundObligation::query()->whereKey($approved['refund_obligation_id'])->firstOrFail();
        $intent = $this->createIntent($obligation, '250000');
        app(PostRefundPayout::class)->handle($this->actor, 'b17-literal-refund', $this->confirmationInput($intent, '250000'));
        $manager = $this->movementActor(['cash.remit', 'cash.handover']);
        $movement = $this->createMovement($manager, '8000000');
        $this->confirmMovement($manager, $this->movementConfirmation($movement, '8000000'));
        $count = $this->closeCashCount($this->beginCashCount(), '1240000');
        $this->assertSame(['1250000', '1240000', '-10000'], [$count->expected_amount, $count->counted_amount, $count->difference_amount]);
        $totals = $count->source_manifest['totals'];
        $this->assertSame(['500000', '9000000', '250000', '8000000'],
            [$totals['opening_amount'], $totals['retained_receipts_amount'], $totals['actual_payout_amount'], $totals['actual_remittance_amount']]);
        $unchanged = $this->rowDigests(['cash_events', 'cash_sessions', 'receivable_entries', 'customer_site_accounts', 'cash_counts']);
        $created = app(CreateCashHandover::class)->handle($this->actor, 'b17-literal-handover', ['cash_count_id' => $count->id, 'expected_version' => $count->version]);
        app(SendCashHandover::class)->handle($this->actor, 'b17-literal-send', ['handover_id' => $created['document_id'], 'expected_version' => 1,
            'lines' => [['destination_type' => 'NEXT_SHIFT', 'recipient_id' => $this->actor->id, 'amount' => '500000'],
                ['destination_type' => 'MANAGER', 'recipient_id' => $manager->id, 'amount' => '740000']]]);
        foreach (CashHandoverLine::query()->where('handover_id', $created['document_id'])->orderBy('line_no')->get() as $line) {
            $receiver = $line->destination_type === 'MANAGER' ? $manager : $this->actor;
            $received = app(ReceiveCashHandover::class)->handle($receiver, 'b17-literal-receive-'.$line->line_no,
                ['handover_line_id' => $line->id, 'expected_version' => 1, 'actual_amount' => $line->amount_sent,
                    'same_keeper_recount' => $receiver->is($this->actor), 'evidence_note' => 'Người nhận tự đếm và nhận đúng phần tiền bàn giao.']);
            $this->assertSame($line->destination_type === 'NEXT_SHIFT', $received['cash_source_id'] !== null);
        }
        $this->assertSame($unchanged, $this->rowDigests(array_keys($unchanged)));
        $this->assertSame('1240000', (string) DB::table('cash_handover_receipts')->sum('accepted_amount'));
        $this->assertLedgersReconcile();
    }

    public function test_cn45_verified_nondelivery_then_real_counting_and_closed_guards_preserve_unpaid_obligation(): void
    {
        $this->prepareCheckout();
        $resolution = $this->receiveHistoricalManualSplitReturn(Sale::query()->whereKey($this->checkout()['document_id'])->firstOrFail());
        $approved = $this->approveReturn($this->returnApprovalInput($resolution));
        $obligation = RefundObligation::query()->whereKey($approved['refund_obligation_id'])->firstOrFail();
        $intent = $this->createIntent($obligation);
        $before = $this->rowDigests();
        $this->domain('CASH_COUNT_PENDING_OUTGOING', fn () => $this->beginCashCount());
        $this->assertSame($before, $this->rowDigests());
        app(CancelPayoutIntent::class)->handle($this->actor, 'b17-cn45-nondelivery', ['schema' => 1, 'payout_intent_id' => $intent->id,
            'expected_version' => 1, 'confirmed_not_delivered' => true, 'reason' => 'Cả hai bên đã xác minh chưa giao khoản tiền này.']);
        $count = $this->beginCashCount();
        $this->assertSame('250000', $count->expected_amount);
        $input = $this->payoutIntentInput($obligation->fresh());
        $before = $this->rowDigests();
        $this->domain('SHIFT_COUNTING', fn () => app(PreviewRefundPayoutIntent::class)->handle($this->actor, $input));
        $this->assertSame($before, $this->rowDigests());
        $this->closeCashCount($count);
        $before = $this->rowDigests();
        $this->domain('SHIFT_CLOSED', fn () => app(PreviewRefundPayoutIntent::class)->handle($this->actor, $input));
        $this->assertSame($before, $this->rowDigests());
        $this->assertSame(['0', '125000', '0'], [$obligation->fresh()->paid_amount, $obligation->fresh()->remaining_amount, $obligation->fresh()->reserved_amount]);
        $this->assertLedgersReconcile();
    }

    public function test_cn63_partial_receipt_opens_only_actual_then_late_receipt_funds_once_and_preserves_original_count(): void
    {
        $this->prepareCheckout();
        $this->collect('500000');
        $count = $this->closeCashCount($this->beginCashCount());
        $closedCash = $this->checkoutSession;
        $frozen = $this->rowDigests(['cash_counts', 'shift_close_snapshots']);
        $created = app(CreateCashHandover::class)->handle($this->actor, 'b17-cn63-handover', ['cash_count_id' => $count->id, 'expected_version' => $count->version]);
        app(SendCashHandover::class)->handle($this->actor, 'b17-cn63-send', ['handover_id' => $created['document_id'], 'expected_version' => 1,
            'lines' => [['destination_type' => 'NEXT_SHIFT', 'recipient_id' => $this->actor->id, 'amount' => '500000']]]);
        $line = CashHandoverLine::query()->where('handover_id', $created['document_id'])->sole();
        $input = ['handover_line_id' => $line->id, 'expected_version' => 1, 'actual_amount' => '400000', 'same_keeper_recount' => true,
            'evidence_note' => 'Đếm lại và chuyển trách nhiệm, thực nhận 400000 đồng; 100000 đồng vẫn chờ.'];
        $first = app(ReceiveCashHandover::class)->handle($this->actor, 'b17-cn63-first', $input);
        $this->assertRefundResult($first, app(ReceiveCashHandover::class)->handle($this->actor, 'b17-cn63-first', $input));
        $period = app(CreateBusinessPeriod::class)->handle($this->actor, 'b17-cn63-period', ['start_date' => '2026-12-05', 'end_date' => '2026-12-06']);
        app(ActivateBusinessPeriod::class)->handle($this->actor, 'b17-cn63-activate', ['business_period_id' => $period['document_id'], 'version' => 1]);
        // Internal B13 fixture admission; public money activation remains a B19 gate.
        $opened = app(CashOpeningCommand::class)->handle($this->actor, 'b17-cn63-open', $this->site->id, $period['document_id'],
            ['opening_amount' => '400000', 'cash_source_ids' => [$first['cash_source_id']]]);
        $target = CashSession::query()->whereKey($opened['cash_session_id'])->firstOrFail();
        $this->assertSame(['400000', '100000'], [$target->posted_balance, $line->fresh()->outstanding_amount]);
        $lateInput = [...$input, 'expected_version' => 2, 'actual_amount' => '100000', 'evidence_note' => 'Đã thực nhận thêm 100000 đồng còn thiếu.'];
        $late = app(ReceiveCashHandover::class)->handle($this->actor, 'b17-cn63-late', $lateInput);
        $this->assertSame('400000', $target->fresh()->posted_balance);
        $fundInput = $this->fundInput($target, CashSource::query()->whereKey($late['cash_source_id'])->firstOrFail());
        $funded = app(FundCashSession::class)->handle($this->actor, 'b17-cn63-fund', $fundInput);
        $before = $this->rowDigests();
        $this->assertRefundResult($late, app(ReceiveCashHandover::class)->handle($this->actor, 'b17-cn63-late', $lateInput));
        $this->assertRefundResult($funded, app(FundCashSession::class)->handle($this->actor, 'b17-cn63-fund', $fundInput));
        $this->assertSame($before, $this->rowDigests());
        $this->assertSame(['500000', '500000', '0', 'ACCEPTED'], [$target->fresh()->posted_balance,
            $closedCash->fresh()->posted_balance, $line->fresh()->outstanding_amount, $line->fresh()->status]);
        $this->assertSame($frozen, $this->rowDigests(array_keys($frozen)));
        $this->assertSame(['OPENING', 'FUNDING'], DB::table('cash_source_uses')->whereIn('cash_source_id', [$first['cash_source_id'], $late['cash_source_id']])
            ->orderBy('purpose', 'desc')->pluck('purpose')->all());
        $graph = app(ReadSnapshot::class)->run(fn (): array => app(CashHandoverState::class)->read(CashHandover::query()->whereKey($created['document_id'])->firstOrFail()));
        $this->assertCount(2, $graph['receipts']);
        $this->assertCount(2, $graph['source_uses']);
        $this->assertLedgersReconcile();
    }
}
