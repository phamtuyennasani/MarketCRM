<?php

declare(strict_types=1);

namespace App\Modules\Cash\Sources;

use App\Models\CashSession;
use App\Models\CashSource;
use App\Models\CashSourceUse;
use App\Models\PaymentReceipt;
use App\Models\RefundPayout;
use App\Models\RequestResult;
use App\Models\User;
use App\Modules\Payments\CashClose\Services\CashHandoverSourceProof;
use App\Modules\Payments\Sources\PaymentSourceProof;
use App\Support\Decimal\Money;
use App\Support\Errors\DomainError;
use Illuminate\Database\Eloquent\Collection;

/** Typed M08 source proof; callers cannot register arbitrary cash deltas. */
final class CashSourceRegistry
{
    public function __construct(private PaymentSourceProof $payments, private CashHandoverSourceProof $handovers) {}

    public function refundPayout(string $id, bool $lock = false, ?string $connection = null): RefundPayout
    {
        return RefundPayout::on($connection)->whereKey($id)->when($lock, fn ($query) => $query->lockForUpdate())->firstOrFail();
    }

    /** @return array{amount:string,uses:Collection<int,CashSourceUse>,payment_receipt_id?:string} */
    public function prove(User $actor, CashSession $session, string $eventType, string $sourceType, string $sourceId): array
    {
        if ($eventType === 'CUSTOMER_RECEIPT' && $sourceType === 'PAYMENT_RECEIPT') {
            $receipt = PaymentReceipt::query()->whereKey($sourceId)->lockForUpdate()->firstOrFail();
            $proof = $this->payments->receipt($receipt, 'POSTING', $actor);
            if ($receipt->cash_session_id !== $session->id || $receipt->site_id !== $session->site_id
                || $receipt->shift_id !== $session->shift_id || $receipt->business_period_id !== $session->business_period_id
                || $session->state !== 'OPEN' || $session->opening_event_id === null || ! Money::of($proof['amount'])->isPositive()) {
                $this->invalid();
            }

            return ['amount' => $proof['amount'], 'uses' => new Collection, 'payment_receipt_id' => $receipt->id];
        }
        if ($eventType === 'OPENING' && $sourceType === 'CASH_SESSION' && $sourceId === $session->id) {
            if ($session->state !== 'POSTING' || $session->opened_by !== $actor->id || $session->opening_event_id !== null || $session->last_sequence !== '0') {
                $this->invalid();
            }
            $uses = CashSourceUse::query()->where('cash_session_id', $session->id)->orderBy('cash_source_id')->lockForUpdate()->get();
            if ($uses->isEmpty() || $uses->contains(fn (CashSourceUse $use): bool => $use->purpose !== 'OPENING')) {
                $this->invalid();
            }
            $total = Money::of('0');
            foreach ($uses as $use) {
                $this->use($actor, $session, $use);
                $source = CashSource::query()->whereKey($use->cash_source_id)->lockForUpdate()->firstOrFail();
                $this->source($session, $use, $source);
                if (Money::of($session->opening_amount)->isZero()) {
                    if ($uses->count() !== 1 || $source->source_kind !== 'ZERO_OPENING_COUNT' || $source->intended_shift_id !== $session->shift_id
                        || $source->intended_business_period_id !== $session->business_period_id || $source->receiver_id !== $actor->id || $source->giver_id !== null) {
                        $this->invalid();
                    }
                } elseif (! in_array($source->source_kind, ['MANAGER_FUNDING_RECEIPT', 'HANDOVER_RECEIPT'], true) || ! Money::of($source->confirmed_amount)->isPositive()) {
                    $this->invalid();
                }
                $total = $total->plus(Money::of($use->amount));
            }
            if ($total->compareTo(Money::of($session->opening_amount)) !== 0) {
                $this->invalid();
            }

            return ['amount' => $total->toString(), 'uses' => $uses];
        }
        if ($eventType === 'FUNDING' && $sourceType === 'CASH_SOURCE_USE') {
            if ($session->state !== 'OPEN' || $session->opening_event_id === null) {
                $this->invalid();
            }
            $use = CashSourceUse::query()->whereKey($sourceId)->lockForUpdate()->firstOrFail();
            $this->use($actor, $session, $use);
            if ($use->purpose !== 'FUNDING' || ! Money::of($use->amount)->isPositive()) {
                $this->invalid();
            }
            $source = CashSource::query()->whereKey($use->cash_source_id)->lockForUpdate()->firstOrFail();
            $this->source($session, $use, $source);
            if (! in_array($source->source_kind, ['MANAGER_FUNDING_RECEIPT', 'HANDOVER_RECEIPT'], true)) {
                $this->invalid();
            }

            return ['amount' => $use->amount, 'uses' => new Collection([$use])];
        }

        throw new DomainError('CASH_SOURCE_UNSUPPORTED', 'Loại nguồn tiền chưa được triển khai.');
    }

    private function use(User $actor, CashSession $session, CashSourceUse $use): void
    {
        if ($use->status !== 'POSTING' || $use->cash_event_id !== null || $use->actor_id !== $actor->id || $use->cash_session_id !== $session->id
            || $use->site_id !== $session->site_id || $use->shift_id !== $session->shift_id || $use->business_period_id !== $session->business_period_id) {
            $this->invalid();
        }
    }

    private function source(CashSession $session, CashSourceUse $use, CashSource $source): void
    {
        if ($source->status !== 'CONFIRMED' || $source->version !== 1 || $source->site_id !== $session->site_id || $source->confirmed_by !== $source->receiver_id
            || Money::of($source->confirmed_amount)->compareTo(Money::of($use->amount)) !== 0
            || $source->confirmed_at->isAfter($use->posted_at)
            || CashSourceUse::query()->where('cash_source_id', $source->id)->whereKeyNot($use->id)->exists()) {
            $this->invalid();
        }
        if ($source->source_kind === 'MANAGER_FUNDING_RECEIPT' && ($source->giver_id === null || $source->intended_shift_id !== null || $source->intended_business_period_id !== null)) {
            $this->invalid();
        }
        if ($source->source_kind === 'HANDOVER_RECEIPT') {
            if ($source->handover_receipt_id === null || $source->handover_destination_type !== 'NEXT_SHIFT' || $source->receiver_id !== $use->actor_id
                || $source->intended_shift_id !== null || $source->intended_business_period_id !== null) {
                $this->invalid();
            }
            $receipt = $this->handovers->fundingReceipt($source->handover_receipt_id, $session->site_id, $session->id,
                $session->getConnectionName() ?? 'mysql', true, [$session->id]);
            if ($receipt['cash_source_id'] !== $source->id || $receipt['accepted_amount'] !== $source->confirmed_amount
                || $receipt['giver_id'] !== $source->giver_id || $receipt['receiver_id'] !== $source->receiver_id
                || $receipt['confirmed_by'] !== $source->confirmed_by || $receipt['confirmed_at'] !== $source->confirmed_at->format('Y-m-d H:i:s.u')
                || $receipt['request_result_id'] !== $source->request_result_id) {
                $this->invalid();
            }

            return;
        }
        if ($source->handover_receipt_id !== null || $source->handover_destination_type !== null) {
            $this->invalid();
        }
        $request = RequestResult::query()->whereKey($source->request_result_id)->first();
        $zero = $source->source_kind === 'ZERO_OPENING_COUNT';
        if (! $request || $request->site_id !== $source->site_id || $request->actor_user_id !== $source->confirmed_by
            || $request->operation !== ($zero ? 'shifts.open' : 'cash.sources.confirm')
            || ($zero && ($request->posted_at !== null || $request->result_reference !== null || $request->result_payload !== null))
            || (! $zero && ($request->posted_at === null || $request->result_reference !== $source->id))) {
            $this->invalid();
        }
    }

    private function invalid(): never
    {
        throw new DomainError('CASH_SOURCE_PROOF_INVALID', 'Nguồn tiền không chứng minh đầy đủ số tiền, người thực hiện và phạm vi ghi sổ.');
    }
}
