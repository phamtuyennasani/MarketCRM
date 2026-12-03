<?php

namespace App\Modules\Payments;

use App\Models\CashSession;
use App\Models\CashSource;
use App\Models\CashSourceUse;
use App\Models\OpeningReceivable;
use App\Models\PaymentReceipt;
use App\Models\ReceivableAdjustment;
use App\Models\User;
use App\Modules\Cash\CashAccess;
use App\Modules\Identity\Access;
use App\Modules\Payments\CashClose\Services\CashCloseResultLookup;
use App\Modules\Payments\CashClose\Services\CashFundMovementResultLookup;
use App\Modules\Payments\Corrections\Services\CorrectionResultLookup;
use App\Modules\Payments\Refunds\Services\RefundResultLookup;
use App\Modules\Payments\Services\SettlementPlan;
use App\Modules\Payments\Sources\PaymentSourceProof;
use App\Support\Errors\DomainError;

final class FinancialResultLookup
{
    public const array OPERATIONS = ['receivables.opening.post', 'receivables.adjustment.post', 'cash.sources.confirm', 'cash.sessions.fund',
        'payments.debt-collections.post', ...CorrectionResultLookup::OPERATIONS, ...RefundResultLookup::OPERATIONS, ...CashCloseResultLookup::OPERATIONS, ...CashFundMovementResultLookup::OPERATIONS];

    public function __construct(private PaymentRuntime $runtime, private Access $access, private CashAccess $cash, private PaymentSourceProof $proof,
        private CorrectionResultLookup $corrections, private RefundResultLookup $refunds, private CashCloseResultLookup $cashClose, private CashFundMovementResultLookup $movements) {}

    public function authorize(User $actor, string $operation, string $siteId): void
    {
        $this->runtime->assertFull();
        if (in_array($operation, CashCloseResultLookup::OPERATIONS, true)) {
            $this->cashClose->authorize($actor, $siteId, $operation);
        } elseif (in_array($operation, CashFundMovementResultLookup::OPERATIONS, true)) {
            if (! $this->access->allows($actor, 'cash.view', $siteId)) {
                $this->access->authorize($actor, 'cash.remit', $siteId);
            }
        } elseif (str_starts_with($operation, 'cash.')) {
            $this->cash->result($actor, $siteId, $operation);
        } else {
            $this->access->authorize($actor, 'payments.view', $siteId);
        }
    }

    /** @param array<string,mixed> $result
     * @return array<string,mixed>
     */
    public function read(User $actor, string $operation, string $siteId, string $requestId, array $result): array
    {
        $this->authorize($actor, $operation, $siteId);
        if (in_array($operation, CashCloseResultLookup::OPERATIONS, true)) {
            return $this->cashClose->read($actor, $operation, $siteId, $requestId, $result);
        }
        if (in_array($operation, CashFundMovementResultLookup::OPERATIONS, true)) {
            return $this->movements->read($actor, $operation, $siteId, $requestId, $result);
        }
        if (in_array($operation, CorrectionResultLookup::OPERATIONS, true)) {
            return $this->corrections->read($actor, $operation, $siteId, $requestId, $result);
        }
        if (in_array($operation, RefundResultLookup::OPERATIONS, true)) {
            return $this->refunds->read($actor, $operation, $siteId, $requestId, $result);
        }
        if ($operation === 'payments.debt-collections.post') {
            return $this->collection($actor, $siteId, $requestId, $result);
        }
        $id = $result['document_id'] ?? '';
        $document = match ($operation) {
            'receivables.opening.post' => OpeningReceivable::query()->whereKey($id)->where('site_id', $siteId)->where('request_result_id', $requestId)->where('status', 'POSTED')->first(),
            'receivables.adjustment.post' => ReceivableAdjustment::query()->whereKey($id)->where('site_id', $siteId)->where('request_result_id', $requestId)->where('status', 'POSTED')->first(),
            'cash.sources.confirm' => CashSource::query()->whereKey($id)->where('site_id', $siteId)->where('request_result_id', $requestId)->where('status', 'CONFIRMED')->first(),
            'cash.sessions.fund' => CashSession::query()->whereKey($id)->where('site_id', $siteId)->first(),
            default => null,
        };
        $type = match ($operation) {
            'receivables.opening.post' => 'OPENING_RECEIVABLE', 'receivables.adjustment.post' => 'RECEIVABLE_ADJUSTMENT',
            'cash.sources.confirm' => 'CASH_SOURCE', default => 'CASH_SESSION',
        };
        if (! $document || ($result['type'] ?? null) !== $type || ($result['site_id'] ?? null) !== $siteId) {
            throw $this->missing();
        }
        if ($operation === 'cash.sessions.fund') {
            $use = CashSourceUse::query()->whereKey($result['cash_source_use_id'] ?? '')->where('cash_session_id', $id)
                ->where('site_id', $siteId)->where('actor_id', $actor->id)->where('purpose', 'FUNDING')->where('status', 'POSTED')->first();
            if (! $use || $use->cash_event_id !== ($result['cash_event_id'] ?? null) || $use->cash_source_id !== ($result['cash_source_id'] ?? null)) {
                throw $this->missing();
            }
        }

        return array_intersect_key($result, array_flip(['document_id', 'type', 'opening_receivable_id', 'adjustment_id', 'account_id', 'customer_id', 'site_id',
            'entry_id', 'version', 'balance', 'last_sequence', 'initialization_status', 'posted_at', 'signed_amount',
            'cash_source_id', 'cash_session_id', 'code', 'source_kind', 'confirmed_amount', 'giver_id', 'receiver_id', 'confirmed_by', 'confirmed_at',
            'evidence_note', 'status', 'intended_shift_id', 'intended_business_period_id', 'shift_id', 'business_period_id', 'responsible_user_id',
            'state', 'opening_amount', 'posted_balance', 'opening_event_id', 'opened_by', 'opened_at', 'cash_event_id', 'cash_source_use_id', 'funding_amount']));
    }

    private function missing(): DomainError
    {
        return new DomainError('REQUEST_RESULT_NOT_FOUND', 'Chưa tìm thấy kết quả xác định. Giữ mã yêu cầu để thử lại.', 404);
    }

    /** @param array<string,mixed> $result
     * @return array<string,mixed>
     */
    private function collection(User $actor, string $siteId, string $requestId, array $result): array
    {
        $receipt = PaymentReceipt::query()->whereKey($result['document_id'] ?? '')->where('site_id', $siteId)
            ->where('request_result_id', $requestId)->where('posted_by', $actor->id)->where('status', 'POSTED')
            ->where('kind', 'DEBT_COLLECTION')->first();
        if ($receipt === null) {
            throw $this->missing();
        }
        $proof = $this->proof->receipt($receipt, 'POSTED');
        $plan = $proof['plan'];
        if (! $plan instanceof SettlementPlan) {
            throw $this->missing();
        }
        $expected = [...$plan->toArray(), 'document_id' => $receipt->id, 'type' => 'PAYMENT_RECEIPT', 'status' => 'POSTED', 'version' => 1,
            'receipt_id' => $receipt->id, 'receipt_kind' => 'DEBT_COLLECTION', 'snapshot_id' => null,
            'cash_event_id' => $receipt->cash_event_id, 'credit_entry_id' => null, 'debt_entry_id' => $receipt->debt_entry_id,
            'account_id' => $receipt->account_id, 'account_version_before' => $receipt->account_version_before,
            'account_version_after' => $receipt->account_version_after, 'cash_session_id' => $receipt->cash_session_id,
            'site_id' => $receipt->site_id, 'shift_id' => $receipt->shift_id, 'business_period_id' => $receipt->business_period_id,
            'code' => $receipt->code, 'posted_at' => $receipt->posted_at->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'payment_status' => $plan->paymentStatusAtCheckout];
        unset($expected['operation']);
        foreach ($expected as $key => $value) {
            if (! array_key_exists($key, $result) || $result[$key] !== $value) {
                throw $this->missing();
            }
        }
        $before = $result['cash_session_version_before'] ?? null;
        $after = $result['cash_session_version_after'] ?? null;
        if (! is_int($before) || ! is_int($after) || $before < 1 || $after > 4294967295 || $after !== $before + 1) {
            throw $this->missing();
        }

        return array_intersect_key($result, array_flip([...array_keys($expected), 'cash_session_version_before', 'cash_session_version_after']));
    }
}
