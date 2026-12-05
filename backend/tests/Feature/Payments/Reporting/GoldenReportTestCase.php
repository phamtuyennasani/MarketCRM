<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Reporting;

use App\Models\CashCount;
use App\Models\CashHandoverLine;
use App\Models\CashSession;
use App\Models\Customer;
use App\Models\PaymentReceipt;
use App\Models\RefundObligation;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\StockCount;
use App\Models\User;
use App\Modules\Cash\Actions\FundCashSession;
use App\Modules\Inventory\StockCountCommands;
use App\Modules\Payments\Actions\CollectDebt;
use App\Modules\Payments\CashClose\Actions\ApproveCashCount;
use App\Modules\Payments\CashClose\Actions\CreateCashHandover;
use App\Modules\Payments\CashClose\Actions\ReceiveCashHandover;
use App\Modules\Payments\CashClose\Actions\ResolveCashHandover;
use App\Modules\Payments\CashClose\Actions\SaveCashCount;
use App\Modules\Payments\CashClose\Actions\SendCashHandover;
use App\Modules\Payments\CashClose\Actions\SubmitCashCount;
use App\Modules\Payments\Refunds\Actions\PostRefundPayout;
use App\Modules\Receivables\Actions\PostOpeningReceivable;
use App\Modules\Sales\Actions\PostSale;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Support\Clock\Clock;
use DateTimeImmutable;
use Tests\Feature\Payments\CashClose\CashMovementCommandTestCase;
use Tests\Support\CashOpeningCommand;
use Tests\Unit\Shared\FrozenClock;

/** Actual commands throughout; every expected financial total is a separate literal oracle. */
abstract class GoldenReportTestCase extends CashMovementCommandTestCase
{
    /** @return array<string,mixed> */
    protected function goldenReports(): array
    {
        $this->frozen();
        $x = $this->customer;
        $w = Customer::factory()->create(['name' => 'Khách W']);
        $r = Customer::factory()->create(['name' => 'Khách R']);
        $z = Customer::factory()->create(['name' => 'Khách Z']);
        foreach ([[$x, '0', 'X'], [$w, '300000', 'W'], [$r, '100000', 'R'], [$z, '1700000', 'Z']] as [$customer, $amount, $code]) {
            app(PostOpeningReceivable::class)->handle($this->actor, 'golden-opening-'.$code,
                [...$this->openingInput($amount, $customer), 'code' => 'GOLDEN-OPEN-'.$code]);
        }
        $this->activateFixture();
        $keeperA = $this->actor;
        $keeperB = $this->goldenManager('Người giữ ca B');
        $seller = $this->goldenManager('Người bán S');
        $collector = $this->goldenManager('Người thu C');
        $manager = $this->goldenManager('Quản lý M');

        // Real prehistory creates O0; no invented obligation or money graph.
        $this->at('2026-12-03T10:00:00Z');
        $this->checkoutSession = $this->openCash(key: 'golden-prehistory-open');
        $this->shift = $this->checkoutSession->shift_id;
        $sale0 = app(PostSale::class)->handle($this->actor, 'golden-prehistory-sale',
            $this->confirmCheckout($this->checkoutInput('500000', 'RETAIL', '5', '100000')));
        $return0 = $this->receiveHistoricalManualSplitReturn(Sale::query()->whereKey($sale0['document_id'])->firstOrFail(), '2.5', 'golden-prehistory-return');
        $decision0 = $this->approveReturn([...$this->returnApprovalInput($return0, '250000', '0', '500000', '0'),
            'recipient_reference' => 'Người mua lẻ cầm phiếu nguồn đã đối chiếu, chờ nhận hoàn 250000.'], 'golden-prehistory-approve');
        $o0 = RefundObligation::query()->whereKey($decision0['refund_obligation_id'])->firstOrFail();
        $preCount = $this->goldenClose('prehistory', '500000');
        $preHandover = $this->goldenSend($preCount, [['destination_type' => 'NEXT_SHIFT', 'recipient_id' => $keeperA->id, 'amount' => '500000']], 'prehistory');
        $preLine = CashHandoverLine::query()->where('handover_id', $preHandover)->sole();
        $received0 = $this->goldenReceive($keeperA, $preLine, '500000', 'prehistory', true);

        $this->at('2026-12-04T10:00:00Z');
        $this->goldenNextCash('2026-12-04', '2026-12-05', $keeperA, '500000', [$received0['cash_source_id']], 'A');
        $sessionA = $this->checkoutSession;
        $this->customer = $x;
        $sale = app(PostSale::class)->handle($seller, 'golden-A-sale',
            $this->confirmCheckout($this->checkoutInput('7000000', 'WHOLESALE', '100', '100000'), $seller));
        $this->customer = $z;
        $this->goldenCollect($collector, '1700000', 'Z');
        $this->customer = $w;
        $collection = $this->goldenCollect($collector, '300000', 'W');
        $intent0 = $this->createIntent($o0, '250000', 'golden-A-o0-intent', 'GOLDEN-O0');
        app(PostRefundPayout::class)->handle($this->actor, 'golden-A-o0-paid', $this->confirmationInput($intent0, '250000'));
        $movement = $this->createMovement($manager, '8000000', 'golden-A-remit-create');
        $this->confirmMovement($manager, $this->movementConfirmation($movement, '8000000'), 'golden-A-remit-confirm');
        $countA = $this->goldenClose('A', '1240000');
        $handover = $this->goldenSend($countA, [
            ['destination_type' => 'NEXT_SHIFT', 'recipient_id' => $keeperB->id, 'amount' => '740000'],
            ['destination_type' => 'MANAGER', 'recipient_id' => $manager->id, 'amount' => '500000'],
        ], 'A');
        $next = CashHandoverLine::query()->where('handover_id', $handover)->where('destination_type', 'NEXT_SHIFT')->sole();
        $managerLine = CashHandoverLine::query()->where('handover_id', $handover)->where('destination_type', 'MANAGER')->sole();
        $first = $this->goldenReceive($keeperB, $next, '500000', 'B-first');
        $this->goldenReceive($manager, $managerLine, '450000', 'manager-partial');
        $beforeCorrection = app(Clock::class)->now()->format('Y-m-d\TH:i:s.u\Z');

        $this->at('2026-12-05T10:00:00Z');
        $this->goldenNextCash('2026-12-05', '2026-12-06', $keeperB, '500000', [$first['cash_source_id']], 'B');
        $sessionB = $this->checkoutSession;
        $late = $this->goldenReceive($keeperB, $next->fresh(), '240000', 'B-late');
        app(FundCashSession::class)->handle($keeperB, 'golden-B-funding', ['site_id' => $this->site->id, 'shift_id' => $this->shift,
            'cash_session_id' => $sessionB->id, 'version' => $sessionB->fresh()->version, 'cash_source_id' => $late['cash_source_id']]);
        $this->actor = $keeperB;
        $this->correctCustomer = $r;
        $receipt = PaymentReceipt::query()->whereKey($collection['receipt_id'])->firstOrFail();
        $correction = $this->createCorrection($this->correctionCustomerInput($receipt), 'golden-B-correction');
        $this->approveCorrection($correction, 'golden-B-correction-approve');
        $o1 = RefundObligation::query()->where('source_type', 'CORRECTION')->where('source_id', $correction->id)->sole();
        $afterApproval = app(Clock::class)->now()->format('Y-m-d\TH:i:s.u\Z');
        $this->at('2026-12-05T10:01:00Z');
        $intent1 = $this->createIntent($o1, '100000', 'golden-B-o1-intent1', 'GOLDEN-O1-1');
        $pendingAt = app(Clock::class)->now()->format('Y-m-d\TH:i:s.u\Z');
        $this->at('2026-12-05T10:02:00Z');
        app(PostRefundPayout::class)->handle($this->actor, 'golden-B-o1-paid1', $this->confirmationInput($intent1, '100000'));
        $partialAt = app(Clock::class)->now()->format('Y-m-d\TH:i:s.u\Z');
        $this->at('2026-12-05T10:03:00Z');
        $intent2 = $this->createIntent($o1->fresh(), '100000', 'golden-B-o1-intent2', 'GOLDEN-O1-2');
        app(PostRefundPayout::class)->handle($this->actor, 'golden-B-o1-paid2', $this->confirmationInput($intent2, '100000'));
        app(ResolveCashHandover::class)->handle($this->actor, 'golden-B-manager-paper', ['handover_line_id' => $managerLine->id,
            'expected_version' => $managerLine->fresh()->version, 'amount' => '50000', 'responsible_user_id' => $keeperA->id,
            'reason' => 'Xác minh thiếu khi giao tiền, quyết định trách nhiệm phần chưa nhận.', 'evidence_note' => 'Hai bên đối chiếu biên bản; không ghi đây là thực nhận hoặc nguồn quỹ.']);
        $countB = $this->goldenClose('B', '540000');
        $this->customer = $x;

        return ['period_a' => $sessionA->business_period_id, 'period_b' => $sessionB->business_period_id, 'session_a' => $sessionA->id,
            'session_b' => $sessionB->id, 'count_a' => $countA->id, 'count_b' => $countB->id, 'handover_id' => $handover,
            'sale_id' => $sale['document_id'], 'receipt_id' => $receipt->id, 'correction_id' => $correction->id,
            'o0' => $o0->id, 'o1' => $o1->id, 'seller_id' => $seller->id, 'collector_id' => $collector->id, 'keeper_a' => $keeperA->id,
            'keeper_b' => $keeperB->id, 'manager_id' => $manager->id, 'x' => $x->id, 'w' => $w->id, 'r' => $r->id, 'z' => $z->id,
            'before_correction' => $beforeCorrection, 'after_approval' => $afterApproval, 'pending_at' => $pendingAt, 'partial_at' => $partialAt,
            'as_of' => app(Clock::class)->now()->format('Y-m-d\TH:i:s.u\Z')];
    }

    /** @param list<string> $quantities */
    protected function stock(array $quantities = ['8', '30']): void
    {
        parent::stock(['80', '80']);
    }

    protected function at(string $instant): void
    {
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable($instant)));
    }

    private function goldenManager(string $name): User
    {
        $user = User::factory()->create(['name' => $name]);
        $user->roles()->attach(Role::query()->where('code', 'manager')->sole());
        $user->sites()->attach($this->site);

        return $user;
    }

    /** @param list<string> $sources */
    private function goldenNextCash(string $start, string $end, User $keeper, string $amount, array $sources, string $tag): void
    {
        $period = app(CreateBusinessPeriod::class)->handle($this->actor, 'golden-period-'.$tag, ['start_date' => $start, 'end_date' => $end]);
        app(ActivateBusinessPeriod::class)->handle($this->actor, 'golden-activate-'.$tag, ['business_period_id' => $period['document_id'], 'version' => 1]);
        $opened = app(CashOpeningCommand::class)->handle($keeper, 'golden-cash-'.$tag, $this->site->id, $period['document_id'],
            ['opening_amount' => $amount, 'cash_source_ids' => $sources]);
        $this->checkoutSession = CashSession::query()->whereKey($opened['cash_session_id'])->firstOrFail();
        $this->shift = $this->checkoutSession->shift_id;
    }

    /** @return array<string,mixed> */
    private function goldenCollect(User $collector, string $amount, string $tag): array
    {
        return app(CollectDebt::class)->handle($collector, 'golden-A-collection-'.$tag, $this->confirmCollection($this->collectionInput($amount), $collector));
    }

    private function goldenClose(string $tag, string $counted): CashCount
    {
        $commands = app(StockCountCommands::class);
        $shift = Shift::query()->whereKey($this->shift)->firstOrFail();
        $result = $commands->begin($this->actor, 'golden-count-begin-'.$tag, ['site_id' => $this->site->id, 'expected_shift_id' => $shift->id, 'version' => $shift->version]);
        $count = CashCount::query()->whereKey($result['cash_count_id'])->firstOrFail();
        app(SaveCashCount::class)->handle($this->actor, 'golden-count-save-'.$tag, ['cash_count_id' => $count->id, 'expected_version' => $count->version,
            'counted_amount' => $counted, 'reason' => 'Đếm tiền thực tế, ghi riêng chênh lệch so với quỹ kỳ vọng.']);
        app(SubmitCashCount::class)->handle($this->actor, 'golden-count-submit-'.$tag, ['cash_count_id' => $count->id, 'expected_version' => $count->fresh()->version]);
        app(ApproveCashCount::class)->handle($this->actor, 'golden-count-approve-'.$tag, ['cash_count_id' => $count->id, 'expected_version' => $count->fresh()->version]);
        $stock = StockCount::query()->whereKey($count->stock_count_id)->firstOrFail();
        $lines = $stock->lines()->orderBy('line_no')->get()->map(fn ($line): array => ['id' => $line->id, 'actual_qty' => $line->book_qty,
            'new_waste_qty' => '0.000', 'waste_reason_id' => null, 'adjustment_reason_id' => null, 'verification_note' => null, 'notes' => null])->all();
        $commands->change($this->actor, $stock->id, 'golden-stock-save-'.$tag, ['version' => $stock->version, 'lines' => $lines], 'save');
        $commands->change($this->actor, $stock->id, 'golden-stock-submit-'.$tag, ['version' => $stock->fresh()->version], 'submit');
        $commands->change($this->actor, $stock->id, 'golden-stock-approve-'.$tag, ['version' => $stock->fresh()->version], 'approve');
        $commands->close($this->actor, $this->shift, 'golden-close-'.$tag, ['version' => $shift->fresh()->version, 'stock_count_id' => $stock->id,
            'stock_count_version' => $stock->fresh()->version, 'cash_count_id' => $count->id, 'cash_count_version' => $count->fresh()->version]);

        return CashCount::query()->whereKey($count->id)->firstOrFail();
    }

    /** @param list<array<string,mixed>> $lines */
    private function goldenSend(CashCount $count, array $lines, string $tag): string
    {
        $created = app(CreateCashHandover::class)->handle($this->actor, 'golden-handover-'.$tag, ['cash_count_id' => $count->id, 'expected_version' => $count->version]);
        app(SendCashHandover::class)->handle($this->actor, 'golden-send-'.$tag, ['handover_id' => $created['document_id'], 'expected_version' => 1, 'lines' => $lines]);

        return $created['document_id'];
    }

    /** @return array<string,mixed> */
    private function goldenReceive(User $actor, CashHandoverLine $line, string $amount, string $tag, bool $sameKeeper = false): array
    {
        return app(ReceiveCashHandover::class)->handle($actor, 'golden-receive-'.$tag, ['handover_line_id' => $line->id,
            'expected_version' => $line->version, 'actual_amount' => $amount, 'same_keeper_recount' => $sameKeeper,
            'evidence_note' => 'Người nhận tự đếm và xác nhận đúng số thực giao cho lần này.']);
    }
}
