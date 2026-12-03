<?php

namespace App\Modules\Payments;

use App\Models\CashSession;
use App\Models\CashSource;
use App\Models\CashSourceUse;
use App\Models\OpeningReceivable;
use App\Models\ReceivableAdjustment;
use App\Models\User;
use App\Modules\Cash\CashAccess;
use App\Modules\Identity\Access;
use App\Support\Errors\DomainError;

final class FinancialResultLookup
{
    public const array OPERATIONS = ['receivables.opening.post', 'receivables.adjustment.post', 'cash.sources.confirm', 'cash.sessions.fund'];

    public function __construct(private PaymentRuntime $runtime, private Access $access, private CashAccess $cash) {}

    public function authorize(User $actor, string $operation, string $siteId): void
    {
        $this->runtime->assertFull();
        if (str_starts_with($operation, 'cash.')) {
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
}
