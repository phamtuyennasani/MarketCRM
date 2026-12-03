<?php

declare(strict_types=1);

namespace App\Modules\Payments;

use App\Models\RequestResult;
use App\Models\Sale;
use App\Models\SaleSettlementSnapshot;
use App\Models\StockEvent;
use App\Models\User;
use App\Modules\Payments\Contracts\CheckoutContextProvider;
use App\Modules\Payments\Sources\PaymentSourceProof;
use App\Support\Errors\DomainError;

final class CheckoutResultLookup
{
    public function __construct(private PaymentRuntime $runtime, private CheckoutContextProvider $access, private PaymentSourceProof $proof) {}

    /** Current read rights plus persisted typed source proof, never free-form result payload.
     * @param  array<string,mixed>  $result
     * @return array<string,mixed>
     */
    public function read(User $actor, Sale $sale, RequestResult $request, array $result): array
    {
        $this->access->result($actor, $sale);
        $this->runtime->assertFull();
        if ($request->actor_user_id !== $actor->id || $request->site_id !== $sale->site_id || $request->operation !== 'sales.post'
            || $request->result_reference !== $sale->id || $request->posted_at === null) {
            throw $this->missing();
        }
        $snapshot = SaleSettlementSnapshot::query()->where('sale_id', $sale->id)->where('request_result_id', $request->id)->first();
        if ($snapshot === null) {
            throw $this->missing();
        }
        $proof = $this->proof->settlement($snapshot, 'POSTED');
        $plan = $proof['plan'];
        $receipt = $proof['receipt'];
        $event = StockEvent::query()->where('type', 'SALE')->where('source_document_type', 'SALE')->where('source_document_id', $sale->id)->sole();
        $expected = [...$plan->toArray(), 'document_id' => $sale->id, 'status' => 'POSTED', 'version' => 1,
            'total_qty' => $sale->total_qty, 'total_amount' => $snapshot->total_at_checkout, 'stock_event_id' => $event->id,
            'shift_id' => $sale->shift_id, 'business_period_id' => $sale->business_period_id,
            'posted_at' => $sale->posted_at->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'snapshot_id' => $snapshot->id, 'receipt_id' => $snapshot->receipt_id, 'receipt_kind' => $receipt?->kind,
            'cash_event_id' => $receipt?->cash_event_id, 'credit_entry_id' => $snapshot->credit_entry_id, 'debt_entry_id' => $receipt?->debt_entry_id,
            'account_id' => $snapshot->account_id, 'account_version_before' => $snapshot->account_version_before,
            'account_version_after' => $snapshot->account_version_after, 'cash_session_id' => $snapshot->cash_session_id,
            'cash_session_version_before' => $snapshot->cash_session_version_before, 'cash_session_version_after' => $snapshot->cash_session_version_after,
            'payment_status' => $plan->paymentStatusAtCheckout];
        unset($expected['operation']);
        foreach ($expected as $key => $value) {
            if (! array_key_exists($key, $result) || $result[$key] !== $value) {
                throw $this->missing();
            }
        }
        if (($result['document_id'] ?? null) !== $sale->id || ($result['total_amount'] ?? null) !== $snapshot->total_at_checkout) {
            throw $this->missing();
        }

        return array_intersect_key($result, array_flip(['document_id', 'status', 'version', 'total_qty', 'total_amount', 'stock_event_id',
            'shift_id', 'business_period_id', 'posted_at', ...array_keys($expected), 'receipt_kind']));
    }

    private function missing(): DomainError
    {
        return new DomainError('REQUEST_RESULT_NOT_FOUND', 'Không tìm thấy kết quả thanh toán hợp lệ của yêu cầu.', 404);
    }
}
