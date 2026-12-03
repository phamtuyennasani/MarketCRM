<?php

declare(strict_types=1);

namespace App\Modules\Cash\Actions;

use App\Models\CashEvent;
use App\Models\CashSession;
use App\Models\PaymentReceipt;
use App\Models\User;
use App\Modules\Cash\CashAccess;
use App\Modules\Cash\CashLocks;
use App\Modules\Cash\Sources\CashSourceRegistry;
use App\Modules\Payments\Refunds\Services\CashReservationState;
use App\Support\Clock\Clock;
use App\Support\Decimal\Money;
use App\Support\Errors\DomainError;
use Brick\Math\BigInteger;
use OverflowException;

final class PostCashEvent
{
    public function __construct(private CashLocks $locks, private CashAccess $access, private CashSourceRegistry $sources, private Clock $clock,
        private PostRefundPayout $refunds, private CashReservationState $reservations, private PostCashFundMovement $movements) {}

    public function postCashFundMovement(User $actor, string $movementId): CashEvent
    {
        return $this->movements->post($actor, $movementId);
    }

    public function postRefundPayout(User $actor, string $payoutId): CashEvent
    {
        return $this->refunds->post($actor, $payoutId);
    }

    /** Receipt identity only; amount/session are persisted source facts, not arbitrary input. */
    public function postReceipt(User $actor, string $receiptId): CashEvent
    {
        $this->locks->transaction();
        $receipt = PaymentReceipt::query()->findOrFail($receiptId);
        $this->access->authorize($actor, 'payments.view', $receipt->site_id);
        $this->access->authorize($actor, 'payments.receive', $receipt->site_id);
        if ($receipt->kind === 'CHECKOUT') {
            $this->access->authorize($actor, 'sales.view', $receipt->site_id);
            $this->access->authorize($actor, 'sales.create', $receipt->site_id);
        }
        $session = CashSession::query()->findOrFail($receipt->cash_session_id);

        return $this->post($actor, $session, 'CUSTOMER_RECEIPT', 'PAYMENT_RECEIPT', $receipt->id, $receipt->retained_amount);
    }

    /** Joins the caller's transaction; no independent command/retry or public arbitrary-delta API. */
    public function post(User $actor, CashSession $session, string $eventType, string $sourceType, string $sourceId, string $amount): CashEvent
    {
        $this->locks->transaction();
        $this->locks->site($session->site_id);
        $shift = $this->locks->shift($session->site_id, $session->shift_id);
        $session = CashSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
        if ($session->business_period_id !== $shift->business_period_id || $session->expected_operating_mode !== 'STOCK_AND_CASH') {
            throw new DomainError('CASH_SESSION_SCOPE_INVALID', 'Phiên quỹ không thuộc đúng ca tiền.');
        }
        $permission = match ($eventType) {
            'OPENING' => 'cash.sessions.open',
            'FUNDING' => 'cash.sessions.fund',
            'CUSTOMER_RECEIPT' => 'payments.receive',
            default => throw new DomainError('CASH_EVENT_UNSUPPORTED', 'Loại phát sinh tiền chưa được triển khai.'),
        };
        $this->access->authorize($actor, $permission, $session->site_id);
        if ($eventType === 'CUSTOMER_RECEIPT') {
            $this->access->authorize($actor, 'payments.view', $session->site_id);
            $receipt = PaymentReceipt::query()->whereKey($sourceId)->firstOrFail();
            if ($receipt->kind === 'CHECKOUT') {
                $this->access->authorize($actor, 'sales.view', $session->site_id);
                $this->access->authorize($actor, 'sales.create', $session->site_id);
            }
        }
        $proof = $this->sources->prove($actor, $session, $eventType, $sourceType, $sourceId);
        $receiptLink = [];
        if ($eventType === 'CUSTOMER_RECEIPT') {
            if (! isset($proof['payment_receipt_id']) || $proof['payment_receipt_id'] !== $sourceId) {
                throw new DomainError('CASH_RECEIPT_PROOF_MISSING', 'Nguồn thu tiền không chứng minh đúng phiếu thu.');
            }
            $receiptLink = ['payment_receipt_id' => $proof['payment_receipt_id']];
        }
        if (Money::of($proof['amount'])->compareTo(Money::of($amount)) !== 0) {
            throw new DomainError('CASH_AMOUNT_PROOF_MISMATCH', 'Số tiền yêu cầu không khớp nguồn đã xác nhận.');
        }
        if (CashEvent::query()->where('source_type', $sourceType)->where('source_id', $sourceId)->where('event_type', $eventType)->exists()) {
            throw new DomainError('CASH_SOURCE_ALREADY_POSTED', 'Nguồn đã được ghi sổ quỹ. Hãy tra kết quả lệnh gốc.');
        }
        $pending = $eventType === 'OPENING' ? 0 : $this->reservations->read($session->id, $session->getConnectionName() ?? 'mysql', true)->body['pending_count'];
        if (BigInteger::of($session->version)->plus($pending + 1)->isGreaterThan(4294967295)
            || BigInteger::of($session->last_sequence)->plus($pending + 1)->isGreaterThan('18446744073709551615')) {
            throw new DomainError('CASH_SEQUENCE_LIMIT', 'Phiên quỹ vượt giới hạn phiên bản hoặc thứ tự ghi sổ.', 422);
        }
        try {
            $balance = Money::of($session->posted_balance)->plus(Money::of($proof['amount']))->toString();
        } catch (OverflowException) {
            throw new DomainError('CASH_AMOUNT_LIMIT', 'Tổng quỹ vượt giới hạn lưu.', 422);
        }
        $event = CashEvent::query()->create([
            'cash_session_id' => $session->id, 'site_id' => $session->site_id, 'shift_id' => $session->shift_id,
            'business_period_id' => $session->business_period_id, 'sequence' => (string) BigInteger::of($session->last_sequence)->plus(1),
            'event_type' => $eventType, 'signed_amount' => $proof['amount'], 'source_type' => $sourceType, 'source_id' => $sourceId,
            'cash_source_use_id' => $eventType === 'FUNDING' ? $sourceId : null, 'actor_id' => $actor->id,
            ...$receiptLink,
            'event_at' => $this->clock->now(), 'posted_at' => $this->clock->now(),
        ]);
        foreach ($proof['uses'] as $use) {
            $use->fill(['cash_event_id' => $event->id, 'status' => 'POSTED'])->save();
        }
        $session->fill(['posted_balance' => $balance, 'last_sequence' => $event->sequence,
            'version' => $eventType === 'OPENING' ? $session->version : $session->version + 1])->save();

        return $event;
    }
}
