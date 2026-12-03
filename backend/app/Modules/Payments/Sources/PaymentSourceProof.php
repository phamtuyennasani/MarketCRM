<?php

declare(strict_types=1);

namespace App\Modules\Payments\Sources;

use App\Models\CashEvent;
use App\Models\CashSession;
use App\Models\Customer;
use App\Models\CustomerSiteAccount;
use App\Models\PaymentReceipt;
use App\Models\ReceiptComponent;
use App\Models\ReceivableEntry;
use App\Models\RequestResult;
use App\Models\Sale;
use App\Models\SaleSettlementSnapshot;
use App\Models\Shift;
use App\Models\StockEvent;
use App\Models\StockLocation;
use App\Models\User;
use App\Modules\Payments\Services\CalculateSettlement;
use App\Modules\Payments\Services\SettlementPlan;
use App\Support\Decimal\Money;
use App\Support\Decimal\Quantity;
use App\Support\Errors\DomainError;
use Brick\Math\BigInteger;
use Illuminate\Database\Eloquent\Model;

/**
 * One persisted graph proof for internal posting and historical reconciliation.
 * POSTED + actor is the finalizer inside its still-pending outer command.
 * POSTED + no actor requires the command itself to have committed.
 */
final class PaymentSourceProof
{
    public function __construct(private CalculateSettlement $calculator) {}

    /** @return array<string,mixed> */
    public function receipt(PaymentReceipt $source, string $phase = 'POSTING', ?User $actor = null): array
    {
        $this->state($source, $phase, $source->posted_by, $actor);
        $this->must(PaymentReceipt::on($source->getConnectionName())->where('request_result_id', $source->request_result_id)->count() === 1, 'PAYMENT_CLAIM_RECEIPT_REUSED');
        $this->must($source->method === 'CASH' && $source->cash_event_type === 'CUSTOMER_RECEIPT', 'RECEIPT_KIND');
        $sale = null;
        $snapshot = null;
        if ($source->kind === 'CHECKOUT') {
            $sale = Sale::on($source->getConnectionName())->find($source->sale_id);
            $this->must($sale !== null, 'RECEIPT_SALE_MISSING');
            $this->saleScope($source, $sale, $source->sale_kind_context, $source->posted_by, $phase === 'POSTING');
            $plan = $this->calculator->checkout($sale->sale_kind, $source->debt_before, $sale->total_amount, $source->amount_tendered);
            $operation = 'sales.post';
            $reference = $sale->id;
            $snapshots = SaleSettlementSnapshot::on($source->getConnectionName())->where('sale_id', $sale->id)->get();
            $snapshot = $snapshots->first();
            $this->must($snapshots->count() === 1 && $snapshot !== null && $snapshot->receipt_id === $source->id, 'RECEIPT_SNAPSHOT');
            $this->must(SaleSettlementSnapshot::on($source->getConnectionName())->where('request_result_id', $source->request_result_id)->count() === 1, 'PAYMENT_CLAIM_SNAPSHOT_REUSED');
            $this->snapshotFacts($snapshot, $plan, $sale, $source, $phase);
        } else {
            $this->must($source->kind === 'DEBT_COLLECTION' && $source->sale_kind_context === 'NONE' && $source->sale_id === null, 'RECEIPT_KIND');
            $plan = $this->calculator->collection($source->debt_before, $source->amount_tendered);
            $operation = 'payments.debt-collections.post';
            $reference = $source->id;
            $this->must(! SaleSettlementSnapshot::on($source->getConnectionName())->where('receipt_id', $source->id)->orWhere('request_result_id', $source->request_result_id)->exists(), 'COLLECTION_HAS_SNAPSHOT');
        }
        $this->must($plan->receiptKind() === $source->kind && Money::of($source->retained_amount)->isPositive(), 'ZERO_OR_WRONG_RECEIPT');
        $this->moneyFields($source, $plan, ['amount_tendered', 'change_amount', 'retained_amount', 'debt_before', 'debt_after']);
        $this->scope($source, $source->sale_kind_context === 'RETAIL', $phase === 'POSTING', $phase === 'POSTED' && $actor !== null);
        $this->accountVersions($source, $plan, $source->sale_kind_context === 'RETAIL');
        $this->claim($source, $operation, $reference, $source->posted_by, $phase, $actor);
        $this->components($source, $plan);
        $events = CashEvent::on($source->getConnectionName())->where('source_type', 'PAYMENT_RECEIPT')->where('source_id', $source->id)->get();
        $cash = $events->first();
        $this->must($events->count() <= 1, 'RECEIPT_DUPLICATE_CASH_EVENT');
        if ($cash !== null) {
            $this->cash($source, $cash);
            if ($actor !== null) {
                $session = CashSession::on($source->getConnectionName())->find($source->cash_session_id);
                $this->must($session !== null && $session->last_sequence === $cash->sequence, 'PAYMENT_FINALIZER_CASH_PROJECTION');
            }
        }
        $entries = ReceivableEntry::on($source->getConnectionName())->where('source_type', 'PAYMENT_RECEIPT')->where('source_id', $source->id)->get();
        $debt = $entries->first();
        if ($phase === 'POSTED') {
            $this->must($events->count() === 1 && $cash !== null && $source->cash_event_id === $cash->id, 'RECEIPT_CASH_COMPLETENESS');
            $this->cash($source, $cash);
            $this->must($entries->count() === (Money::of($plan->debtCollectionAmount)->isPositive() ? 1 : 0), 'RECEIPT_DEBT_COMPLETENESS');
            if ($debt !== null) {
                $this->entry($source, $debt, 'DEBT_COLLECTION', 'payment_receipt_id', '-'.$plan->debtCollectionAmount, $source->posted_by);
                $this->must($source->debt_entry_id === $debt->id, 'RECEIPT_DEBT_BACK_REFERENCE');
            } else {
                $this->must($source->debt_entry_id === null, 'RECEIPT_UNEXPECTED_DEBT_REFERENCE');
            }
            if ($snapshot !== null) {
                $this->credit($snapshot, $plan);
            }
        }

        return ['source' => $source, 'plan' => $plan, 'snapshot' => $snapshot, 'sale' => $sale, 'amount' => $plan->retainedAmount,
            'operation' => $operation, 'permission' => 'payments.receive', 'actor_id' => $source->posted_by,
            'cash_event' => $cash, 'debt_entry' => $debt,
            'entry_type' => 'DEBT_COLLECTION', 'source_leg' => 'DEBT_COLLECTION', 'signed_amount' => '-'.$plan->debtCollectionAmount,
            'typed_column' => 'payment_receipt_id', 'shift_id' => $source->shift_id, 'business_period_id' => $source->business_period_id];
    }

    /** @return array<string,mixed> */
    public function settlement(SaleSettlementSnapshot $source, string $phase = 'POSTING', ?User $actor = null): array
    {
        $this->state($source, $phase, $source->actor_id, $actor);
        $this->must(SaleSettlementSnapshot::on($source->getConnectionName())->where('request_result_id', $source->request_result_id)->count() === 1, 'PAYMENT_CLAIM_SNAPSHOT_REUSED');
        $sale = Sale::on($source->getConnectionName())->find($source->sale_id);
        $this->must($sale !== null, 'SETTLEMENT_SALE_MISSING');
        $this->saleScope($source, $sale, $source->sale_kind, $source->actor_id, $phase === 'POSTING');
        $plan = $this->calculator->checkout($sale->sale_kind, $source->debt_before, $sale->total_amount, $source->amount_tendered);
        $receipt = $source->receipt_id === null ? null : PaymentReceipt::on($source->getConnectionName())->find($source->receipt_id);
        $this->must(PaymentReceipt::on($source->getConnectionName())->where('request_result_id', $source->request_result_id)->count()
            === (Money::of($plan->retainedAmount)->isPositive() ? 1 : 0), 'PAYMENT_CLAIM_RECEIPT_REUSED');
        $this->snapshotFacts($source, $plan, $sale, $receipt, $phase);
        $this->scope($source, $source->sale_kind === 'RETAIL', $phase === 'POSTING', $phase === 'POSTED' && $actor !== null);
        $this->accountVersions($source, $plan, $source->sale_kind === 'RETAIL');
        $this->claim($source, 'sales.post', $sale->id, $source->actor_id, $phase, $actor);
        if ($phase === 'POSTED' && $actor !== null) {
            $session = CashSession::on($source->getConnectionName())->find($source->cash_session_id);
            $this->must($session !== null && $session->version === $source->cash_session_version_after, 'PAYMENT_FINALIZER_SESSION_PROJECTION');
        }
        if ($receipt !== null) {
            // Receipt graph has no recursive call back into settlement().
            $this->receipt($receipt, $phase, $actor);
        } else {
            $this->must(! PaymentReceipt::on($source->getConnectionName())->where('sale_id', $sale->id)->exists(), 'ZERO_SETTLEMENT_HAS_RECEIPT');
        }
        $credit = $phase === 'POSTED' ? $this->credit($source, $plan) : null;

        return ['source' => $source, 'plan' => $plan, 'receipt' => $receipt, 'sale' => $sale, 'operation' => 'sales.post',
            'permission' => 'payments.receive', 'actor_id' => $source->actor_id, 'entry_type' => 'SALE_CREDIT', 'source_leg' => 'SALE_CREDIT',
            'signed_amount' => $plan->debtAddedAtCheckout, 'typed_column' => 'sale_settlement_snapshot_id',
            'shift_id' => $source->shift_id, 'business_period_id' => $source->business_period_id, 'credit_entry' => $credit];
    }

    private function state(PaymentReceipt|SaleSettlementSnapshot $source, string $phase, string $actorId, ?User $actor): void
    {
        $this->must(in_array($phase, ['POSTING', 'POSTED'], true) && $source->status === $phase && $source->version === 1, 'PAYMENT_SOURCE_STATE');
        $this->must($actor === null || $actor->id === $actorId, 'PAYMENT_SOURCE_ACTOR');
        $this->must($phase !== 'POSTING' || $actor !== null, 'POSTING_PROOF_REQUIRES_ACTOR');
    }

    private function scope(PaymentReceipt|SaleSettlementSnapshot $source, bool $retail, bool $posting, bool $finalizing): void
    {
        $connection = $source->getConnectionName();
        $shift = Shift::on($connection)->find($source->shift_id);
        $session = CashSession::on($connection)->find($source->cash_session_id);
        $this->must($shift !== null && $session !== null && $shift->site_id === $source->site_id && $shift->business_period_id === $source->business_period_id
            && $shift->operating_mode === 'STOCK_AND_CASH' && $session->site_id === $source->site_id && $session->shift_id === $shift->id
            && $session->business_period_id === $source->business_period_id && $session->expected_operating_mode === 'STOCK_AND_CASH', 'PAYMENT_SOURCE_SCOPE');
        $this->must(! $posting || ($shift->status === 'OPEN' && $session->state === 'OPEN'), 'PAYMENT_SOURCE_NOT_OPEN');
        if ($retail) {
            $this->must($source->account_id === null && $source->account_version_before === null && $source->account_version_after === null
                && Money::of($source->debt_before)->isZero() && Money::of($source->debt_after)->isZero(), 'RETAIL_HAS_ACCOUNT');
        } else {
            $account = CustomerSiteAccount::on($connection)->find($source->account_id);
            $this->must($account !== null && $source->customer_id !== null && $account->customer_id === $source->customer_id
                && $account->site_id === $source->site_id && $account->initialization_status === 'READY', 'PAYMENT_ACCOUNT_SCOPE');
            $this->must(! $posting || ($account->balance === $source->debt_before && $account->version === $source->account_version_before), 'PAYMENT_ACCOUNT_BEFORE_MISMATCH');
            $this->must(! $finalizing || ($account->balance === $source->debt_after && $account->version === $source->account_version_after), 'PAYMENT_ACCOUNT_AFTER_MISMATCH');
            $this->must($source->account_version_after !== null && $account->version >= $source->account_version_after - ($posting ? 1 : 0), 'PAYMENT_ACCOUNT_VERSION_MISSING');
        }
    }

    private function claim(PaymentReceipt|SaleSettlementSnapshot $source, string $operation, string $reference, string $actorId, string $phase, ?User $actor): void
    {
        $request = RequestResult::on($source->getConnectionName())->find($source->request_result_id);
        $this->must($request !== null && $request->actor_user_id === $actorId && $request->site_id === $source->site_id && $request->operation === $operation, 'PAYMENT_COMMAND_SCOPE');
        $pending = $request->posted_at === null && $request->result_reference === null && $request->result_payload === null;
        $posted = $request->posted_at !== null && $request->result_reference === $reference && is_array($request->result_payload)
            && ($request->result_payload['document_id'] ?? null) === $reference;
        if ($phase === 'POSTING') {
            $this->must($pending, 'PAYMENT_COMMAND_NOT_PENDING');
        } elseif ($actor !== null) {
            $this->must($source->getConnection()->transactionLevel() > 0 && $pending, 'PAYMENT_FINALIZER_COMMAND_INVALID');
        } else {
            $this->must($posted, 'PAYMENT_COMMAND_NOT_POSTED');
        }
    }

    private function saleScope(PaymentReceipt|SaleSettlementSnapshot $source, Sale $sale, string $kind, string $actorId, bool $posting): void
    {
        // Exact nullable equality is intentional: the conditional customer FK is insufficient.
        $this->must($sale->status === 'POSTED' && $sale->site_id === $source->site_id && $sale->shift_id === $source->shift_id
            && $sale->business_period_id === $source->business_period_id && $sale->sale_kind === $kind && $sale->seller_id === $actorId
            && $sale->customer_id === $source->customer_id && in_array($kind, ['RETAIL', 'WHOLESALE'], true), 'PAYMENT_SALE_SCOPE');
        if ($posting && $sale->customer_id !== null) {
            $customer = Customer::on($source->getConnectionName())->find($sale->customer_id);
            $this->must($customer !== null && $customer->is_active && $customer->type === $kind, 'PAYMENT_CUSTOMER_KIND');
        }
        $total = Money::of('0');
        foreach ($sale->groups()->get() as $group) {
            $total = $total->plus(Money::of($group->confirmed_amount));
        }
        $this->must($total->toString() === $sale->total_amount, 'PAYMENT_SALE_TOTAL');
        $events = StockEvent::on($source->getConnectionName())->where('type', 'SALE')->where('source_document_type', 'SALE')->where('source_document_id', $sale->id)->get();
        $event = $events->first();
        $this->must($events->count() === 1 && $event !== null && $event->actor_id === $sale->seller_id, 'PAYMENT_SALE_STOCK_PREDECESSOR');
        $request = RequestResult::on($source->getConnectionName())->find($source->request_result_id);
        $this->must($request !== null && $request->operation === 'sales.post'
            && $event->idempotency_key === hash('sha256', 'SALE|'.$request->request_key), 'PAYMENT_SALE_COMMAND_PREDECESSOR');
        $expected = [];
        $qty = Quantity::of('0');
        $itemTotal = Money::of('0');
        foreach ($sale->items()->get() as $item) {
            $expected[] = $item->lot_id.'|'.Quantity::of('0')->minus(Quantity::of($item->qty))->toString();
            $qty = $qty->plus(Quantity::of($item->qty));
            $itemTotal = $itemTotal->plus(Money::of($item->line_amount));
        }
        $actual = [];
        foreach ($event->movements()->get() as $movement) {
            $location = StockLocation::on($source->getConnectionName())->find($movement->location_id);
            $this->must($movement->site_id === $sale->site_id && $movement->shift_id === $sale->shift_id && $movement->business_period_id === $sale->business_period_id
                && $movement->condition === 'SELLABLE' && $location !== null && $location->type === 'SITE' && $location->site_id === $sale->site_id
                && Quantity::of($movement->qty_delta)->isNegative(), 'PAYMENT_SALE_MOVEMENT_SCOPE');
            $actual[] = $movement->lot_id.'|'.Quantity::of($movement->qty_delta)->toString();
        }
        sort($expected, SORT_STRING);
        sort($actual, SORT_STRING);
        $this->must($expected !== [] && $expected === $actual && $qty->toString() === $sale->total_qty && $itemTotal->toString() === $sale->total_amount, 'PAYMENT_SALE_MOVEMENTS');
    }

    private function snapshotFacts(SaleSettlementSnapshot $source, SettlementPlan $plan, Sale $sale, ?PaymentReceipt $receipt, string $phase): void
    {
        $this->must($source->status === $phase && $source->version === 1 && $source->receipt_kind === 'CHECKOUT'
            && $source->sale_id === $sale->id && $source->site_id === $sale->site_id && $source->shift_id === $sale->shift_id
            && $source->business_period_id === $sale->business_period_id && $source->sale_kind === $sale->sale_kind
            && $source->customer_id === $sale->customer_id && $source->actor_id === $sale->seller_id
            && $source->total_at_checkout === $sale->total_amount && $source->preview_fingerprint === $sale->preview_fingerprint
            && preg_match('/^[a-f0-9]{64}$/D', $source->preview_fingerprint) === 1, 'SETTLEMENT_FACTS');
        $this->moneyFields($source, $plan, ['amount_tendered', 'change_amount', 'retained_amount', 'debt_before', 'debt_after', 'paid_at_checkout', 'debt_added_at_checkout', 'debt_collection_amount']);
        $this->must(($source->receipt_id !== null) === Money::of($plan->retainedAmount)->isPositive(), 'SETTLEMENT_RECEIPT_REQUIRED');
        if ($receipt !== null) {
            $this->must($receipt->id === $source->receipt_id && $receipt->kind === 'CHECKOUT' && $receipt->sale_id === $sale->id
                && $receipt->status === $phase && $receipt->site_id === $source->site_id && $receipt->shift_id === $source->shift_id
                && $receipt->business_period_id === $source->business_period_id && $receipt->cash_session_id === $source->cash_session_id
                && $receipt->sale_kind_context === $source->sale_kind && $receipt->customer_id === $source->customer_id && $receipt->account_id === $source->account_id
                && $receipt->request_result_id === $source->request_result_id && $receipt->posted_by === $source->actor_id
                && $receipt->account_version_before === $source->account_version_before && $receipt->account_version_after === $source->account_version_after, 'SETTLEMENT_RECEIPT_SCOPE');
        } else {
            $this->must($source->receipt_id === null, 'SETTLEMENT_RECEIPT_MISSING');
        }
        $this->versionPair($source->cash_session_version_before, $source->cash_session_version_after, Money::of($plan->retainedAmount)->isPositive(), 'SETTLEMENT_CASH_VERSION');
        $session = CashSession::on($source->getConnectionName())->find($source->cash_session_id);
        $cash = $receipt === null ? null : CashEvent::on($source->getConnectionName())->where('source_type', 'PAYMENT_RECEIPT')->where('source_id', $receipt->id)->first();
        $this->must($session !== null && $session->version >= $source->cash_session_version_after - ($phase === 'POSTING' && $cash === null ? 1 : 0), 'SETTLEMENT_SESSION_VERSION_MISSING');
        if ($phase === 'POSTING') {
            $this->must($session->version === ($cash === null ? $source->cash_session_version_before : $source->cash_session_version_after), 'SETTLEMENT_CASH_VERSION_CHANGED');
        }
    }

    private function components(PaymentReceipt $source, SettlementPlan $plan): void
    {
        $expected = [];
        foreach ($plan->components() as $component) {
            $expected[$component['kind']] = $component['amount'];
        }
        $actual = [];
        foreach (ReceiptComponent::on($source->getConnectionName())->where('receipt_id', $source->id)->get() as $component) {
            $this->must($component->receipt_kind === $source->kind && $component->sale_kind_context === $source->sale_kind_context
                && Money::of($component->amount)->isPositive() && ! array_key_exists($component->kind, $actual), 'RECEIPT_COMPONENT_SCOPE');
            $actual[$component->kind] = $component->amount;
        }
        ksort($expected, SORT_STRING);
        ksort($actual, SORT_STRING);
        $this->must($expected !== [] && $actual === $expected, 'RECEIPT_COMPONENT_AMOUNTS');
    }

    /** @param list<string> $fields */
    private function moneyFields(Model $source, SettlementPlan $plan, array $fields): void
    {
        $expected = $plan->toArray();
        foreach ($fields as $field) {
            $this->must($source->getAttribute($field) === ($expected[$field] ?? null), 'PAYMENT_CALCULATION_MISMATCH');
        }
    }

    private function accountVersions(PaymentReceipt|SaleSettlementSnapshot $source, SettlementPlan $plan, bool $retail): void
    {
        if (! $retail) {
            $changed = Money::of($plan->debtAddedAtCheckout)->isPositive() || Money::of($plan->debtCollectionAmount)->isPositive();
            $this->versionPair($source->account_version_before, $source->account_version_after, $changed, 'PAYMENT_ACCOUNT_VERSION');
        }
    }

    private function versionPair(?int $before, ?int $after, bool $changed, string $code): void
    {
        $this->must($before !== null && $after !== null && $before >= 1 && $after >= 1 && $before <= 4294967295 && $after <= 4294967295
            && BigInteger::of($before)->plus($changed ? 1 : 0)->isEqualTo($after), $code);
    }

    private function cash(PaymentReceipt $source, CashEvent $event): void
    {
        $this->must($event->cash_session_id === $source->cash_session_id && $event->site_id === $source->site_id && $event->shift_id === $source->shift_id
            && $event->business_period_id === $source->business_period_id && $event->actor_id === $source->posted_by
            && $event->event_type === 'CUSTOMER_RECEIPT' && $event->source_type === 'PAYMENT_RECEIPT' && $event->source_id === $source->id
            && $event->payment_receipt_id === $source->id && $event->cash_source_use_id === null && $event->signed_amount === $source->retained_amount, 'RECEIPT_CASH_PROOF');
    }

    private function entry(PaymentReceipt|SaleSettlementSnapshot $source, ReceivableEntry $entry, string $leg, string $column, string $amount, string $actorId): void
    {
        $this->must($entry->account_id === $source->account_id && $entry->customer_id === $source->customer_id && $entry->site_id === $source->site_id
            && $entry->shift_id === $source->shift_id && $entry->business_period_id === $source->business_period_id && $entry->actor_id === $actorId
            && $entry->source_type === ($source instanceof PaymentReceipt ? 'PAYMENT_RECEIPT' : 'SALE_SETTLEMENT_SNAPSHOT') && $entry->source_id === $source->id
            && $entry->entry_type === $leg && $entry->source_leg === $leg && $entry->getAttribute($column) === $source->id
            && $entry->getAttribute($column === 'payment_receipt_id' ? 'sale_settlement_snapshot_id' : 'payment_receipt_id') === null
            && $entry->opening_receivable_id === null && $entry->receivable_adjustment_id === null && $entry->signed_amount === $amount
            && $entry->balance_before === $source->debt_before && $entry->balance_after === $source->debt_after, 'PAYMENT_ENTRY_PROOF');
    }

    private function credit(SaleSettlementSnapshot $source, SettlementPlan $plan): ?ReceivableEntry
    {
        $entries = ReceivableEntry::on($source->getConnectionName())->where('source_type', 'SALE_SETTLEMENT_SNAPSHOT')->where('source_id', $source->id)->get();
        $credit = $entries->first();
        $this->must($entries->count() === (Money::of($plan->debtAddedAtCheckout)->isPositive() ? 1 : 0), 'SETTLEMENT_CREDIT_COMPLETENESS');
        if ($credit !== null) {
            $this->entry($source, $credit, 'SALE_CREDIT', 'sale_settlement_snapshot_id', $plan->debtAddedAtCheckout, $source->actor_id);
            $this->must($source->credit_entry_id === $credit->id, 'SETTLEMENT_CREDIT_BACK_REFERENCE');
        } else {
            $this->must($source->credit_entry_id === null, 'SETTLEMENT_UNEXPECTED_CREDIT_REFERENCE');
        }

        return $credit;
    }

    /** @phpstan-assert true $condition */
    private function must(bool $condition, string $code): void
    {
        if (! $condition) {
            throw new DomainError($code, 'Nguồn thanh toán không chứng minh đủ phạm vi, phép tính, chứng từ và sổ liên quan.', 409);
        }
    }
}
