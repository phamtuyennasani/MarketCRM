<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Sources;

use App\Models\Lot;
use App\Models\RequestResult;
use App\Models\ReturnFinancialResolution;
use App\Models\Sale;
use App\Models\SaleCorrection;
use App\Models\SaleCorrectionLine;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\SaleReturnLine;
use App\Models\SaleSettlementSnapshot;
use App\Models\Shift;
use App\Models\StockEvent;
use App\Models\StockLocation;
use App\Models\WasteDocument;
use App\Modules\Payments\Refunds\Data\CurrentRefundClaim;
use App\Modules\Payments\Refunds\Data\ReturnRegistrationFacts;
use App\Modules\Payments\Refunds\Services\SaleReturnFinancialService;
use App\Modules\Payments\Refunds\Support\RefundGuard as Guard;
use App\Modules\Payments\Sources\PaymentSourceProof;
use App\Modules\Sales\Services\AllocateGroupAmount;
use App\Modules\Sales\Services\AllocatePriceCorrection;
use App\Modules\Sales\Services\AllocateReturnAmount;
use App\Support\Commands\CanonicalPayload;
use App\Support\Decimal\Money;
use App\Support\Decimal\Quantity;
use App\Support\Errors\DomainError;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use OverflowException;

/** Historical B08 proof. No current posting resolver, permission or write side effect. */
final class ReturnStockSourceProof
{
    public function __construct(private CanonicalPayload $payloads, private AllocateReturnAmount $returns,
        private AllocatePriceCorrection $prices, private AllocateGroupAmount $groups, private PaymentSourceProof $payments) {}

    /** Caller owns a consistent report snapshot or the owning Site/Sale locks. */
    public function read(string $kind, string $sourceId, string $connection = 'mysql_report', bool $lock = false,
        ?CurrentRefundClaim $current = null): ReturnRegistrationFacts
    {
        return $this->prove($kind, $sourceId, $connection, $lock, $current, false, null);
    }

    /** The entire current B08 chain, including PRICE after the registered return.
     * Historical registration read() intentionally stops at its immutable source.
     *
     * @return array<string,mixed>
     */
    public function completePrefix(string $kind, string $sourceId, string $connection = 'mysql_report', bool $lock = false,
        ?CurrentRefundClaim $current = null): array
    {
        return $this->prove($kind, $sourceId, $connection, $lock, $current, true, null)->body['source_manifest'];
    }

    /** Rebuild one actual committed prefix selected by its full proof hash.
     * @return array<string,mixed>
     */
    public function historicalPrefix(string $kind, string $sourceId, string $fingerprint, string $connection = 'mysql_report',
        bool $lock = false, ?CurrentRefundClaim $current = null): array
    {
        Guard::check(preg_match('/\A[a-f0-9]{64}\z/D', $fingerprint) === 1, 'REFUND_STOCK_HISTORY');

        return $this->prove($kind, $sourceId, $connection, $lock, $current, true, $fingerprint)->body['source_manifest'];
    }

    private function prove(string $kind, string $sourceId, string $connection, bool $lock,
        ?CurrentRefundClaim $current, bool $complete, ?string $historicalFingerprint): ReturnRegistrationFacts
    {
        Guard::check(in_array($kind, ['RETURN', 'VOID'], true) && preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/D', $sourceId) === 1, 'REFUND_STOCK_SOURCE');
        $target = $kind === 'RETURN'
            ? SaleReturn::on($connection)->whereKey($sourceId)->when($lock, fn ($q) => $q->lockForUpdate())->first()
            : SaleCorrection::on($connection)->whereKey($sourceId)->where('type', 'VOID')->when($lock, fn ($q) => $q->lockForUpdate())->first();
        Guard::check($target !== null && $target->status === 'POSTED' && $target->version === 1, 'REFUND_STOCK_SOURCE');
        $sale = Sale::on($connection)->whereKey($target->sale_id)->when($lock, fn ($q) => $q->lockForUpdate())->first();
        Guard::check($sale !== null && $sale->status === 'POSTED' && $sale->version === 1 && $sale->site_id === $target->site_id, 'REFUND_STOCK_SOURCE');
        $items = array_values($sale->items()->orderBy('id')->when($lock, fn ($q) => $q->lockForUpdate())->get()->all());
        try {
            $states = $this->originalItems($sale, $items, $connection, $lock);
        } catch (InvalidArgumentException|OverflowException) {
            throw new DomainError('REFUND_STOCK_SALE', 'Dòng bán gốc không khớp phân bổ đã ghi.');
        }
        $anchor = $this->originalSale($sale, $items, $connection, $lock);
        $prefix = ['sale' => $sale->only(['id', 'code', 'site_id', 'shift_id', 'business_period_id', 'sale_kind',
            'customer_id', 'seller_id', 'status', 'version', 'total_qty', 'total_amount', 'preview_fingerprint', 'notes']),
            'items' => array_map(fn (SaleItem $item): array => $item->getAttributes(), $items),
            'corrections' => [], 'correction_lines' => [], 'returns' => [], 'return_lines' => []];
        $documents = [...SaleCorrection::on($connection)->where('sale_id', $sale->id)->where('status', 'POSTED')->orderBy('id')
            ->when($lock, fn ($q) => $q->lockForUpdate())->get()->all(),
            ...SaleReturn::on($connection)->where('sale_id', $sale->id)->where('status', 'POSTED')->orderBy('id')
                ->when($lock, fn ($q) => $q->lockForUpdate())->get()->all()];
        $proofs = [];
        $selected = null;
        $selectedProof = null;
        // The before fingerprints form the committed source chain. Time and
        // UUID order cannot select a historical prefix (including tied times).
        while ($documents !== []) {
            $before = $this->payloads->hash($prefix);
            $matches = array_keys(array_filter($documents, fn (SaleCorrection|SaleReturn $doc): bool => $doc->source_fingerprint === $before));
            Guard::check(count($matches) === 1, 'REFUND_STOCK_HISTORY');
            $index = $matches[0];
            $document = $documents[$index];
            unset($documents[$index]);
            Guard::check($document->site_id === $sale->site_id && $document->version === 1 && $document->created_by === $document->posted_by,
                'REFUND_STOCK_HISTORY');
            try {
                if ($document instanceof SaleReturn) {
                    $lines = array_values($document->lines()->orderBy('line_no')->when($lock, fn ($q) => $q->lockForUpdate())->get()->all());
                    $proof = $this->returned($sale, $document, $lines, $states, $connection, $lock, $current);
                } else {
                    $lines = array_values($document->lines()->orderBy('line_no')->when($lock, fn ($q) => $q->lockForUpdate())->get()->all());
                    $proof = $this->corrected($sale, $document, $lines, $states, $connection, $lock, $current);
                }
            } catch (InvalidArgumentException|OverflowException) {
                throw new DomainError('REFUND_STOCK_HISTORY', 'Phân bổ lịch sử nguồn không khớp.');
            }
            $proofs[] = $proof;
            $bucket = $document instanceof SaleReturn ? 'returns' : 'corrections';
            $lineBucket = $document instanceof SaleReturn ? 'return_lines' : 'correction_lines';
            $prefix[$bucket][] = $document->getAttributes();
            $prefix[$lineBucket] = [...$prefix[$lineBucket], ...array_map(fn (Model $line): array => $line->getAttributes(), $lines)];
            foreach ([$bucket, $lineBucket] as $field) {
                usort($prefix[$field], fn (array $a, array $b): int => strcmp($a['id'], $b['id']));
            }
            if ($document->id === $sourceId && (($document instanceof SaleReturn) === ($kind === 'RETURN'))) {
                $selected = $document;
                $selectedProof = $proof;
            }
            $manifest = ['schema' => 1, 'anchor' => $anchor, 'prefix' => $prefix, 'proofs' => $proofs];
            $matchesHistorical = $historicalFingerprint !== null && $this->payloads->hash($manifest) === $historicalFingerprint;
            if ($selected !== null && (! $complete || $documents === [] || $matchesHistorical)) {
                Guard::check($historicalFingerprint === null || $matchesHistorical, 'REFUND_STOCK_HISTORY');

                return new ReturnRegistrationFacts(['source_kind' => $kind, 'source_id' => $sourceId, 'site_id' => $sale->site_id,
                    'sale_id' => $sale->id, 'sale_kind' => $sale->sale_kind, 'customer_id' => $sale->customer_id,
                    'source_shift_id' => $selected->shift_id, 'source_period_id' => $selected->business_period_id,
                    'source_request_result_id' => $selectedProof['claim']['id'], 'source_version' => 1,
                    'source_fingerprint' => $this->payloads->hash($manifest),
                    'return_value' => $selected instanceof SaleReturn ? $selected->total_effective_amount : $selected->effective_void_amount,
                    'source_posted_by' => $selected->posted_by, 'source_posted_at' => $selected->getRawOriginal('posted_at'),
                    'source_manifest' => $manifest], ['site_id' => $sale->site_id, 'sale_ids' => [$sale->id],
                        'customer_ids' => $sale->customer_id === null ? [] : [$sale->customer_id]]);
            }
            Guard::check(! ($document instanceof SaleCorrection && $document->type === 'VOID'), 'REFUND_STOCK_HISTORY');
        }
        throw new DomainError('REFUND_STOCK_HISTORY', 'Không tìm thấy nguồn trong chuỗi lịch sử đã chứng minh.');
    }

    /** @param list<SaleItem> $items
     * @return array<string,array<string,mixed>>
     */
    private function originalItems(Sale $sale, array $items, string $connection, bool $lock): array
    {
        Guard::check($items !== [] && in_array($sale->sale_kind, ['RETAIL', 'WHOLESALE'], true)
            && ($sale->sale_kind !== 'WHOLESALE' || Guard::uuid($sale->customer_id)), 'REFUND_STOCK_SALE');
        $groups = $sale->groups()->orderBy('group_no')->when($lock, fn ($q) => $q->lockForUpdate())->get();
        $states = [];
        $qty = Quantity::of('0');
        $amount = Money::of('0');
        foreach ($groups as $group) {
            $source = array_values(array_filter($items, fn (SaleItem $item): bool => $item->sale_group_id === $group->id));
            usort($source, fn (SaleItem $a, SaleItem $b): int => $a->line_no <=> $b->line_no);
            $inputs = [];
            foreach ($source as $item) {
                $lot = Lot::on($connection)->whereKey($item->lot_id)->when($lock, fn ($q) => $q->lockForUpdate())->first();
                Guard::check($lot !== null && $lot->product_id === $item->product_id && $item->sale_id === $sale->id
                    && $item->product_id === $group->product_id && $item->unit_price === $group->unit_price && ! isset($states[$item->id]), 'REFUND_STOCK_SALE');
                $fifo = $lot->fifo_at->utc()->format('Y-m-d\TH:i:s.u\Z');
                $inputs[] = ['line_no' => $item->line_no, 'lot_id' => $item->lot_id, 'qty' => $item->qty, 'fifo_at' => $fifo,
                    'location_id' => '', 'balance_id' => '', 'balance_version' => 1];
                $states[$item->id] = ['sale_item_id' => $item->id, 'sale_group_id' => $item->sale_group_id, 'lot_id' => $item->lot_id,
                    'product_id' => $item->product_id, 'line_no' => $item->line_no, 'fifo_at' => $fifo,
                    'original_qty' => $item->qty, 'original_amount' => $item->line_amount, 'unit_price' => $item->unit_price,
                    'returned_qty' => '0.000', 'returned_original_amount' => '0', 'price_basis' => null,
                    'basis_consumed_qty' => '0.000', 'basis_returned_amount' => '0', 'remaining_qty' => $item->qty,
                    'effective_remaining_amount' => $item->line_amount];
            }
            $allocated = $this->groups->allocate($group->total_qty, $group->unit_price, $inputs);
            Guard::check($group->rounding_rule === AllocateGroupAmount::ROUNDING_RULE && $allocated['confirmed_amount'] === $group->confirmed_amount, 'REFUND_STOCK_SALE');
            foreach ($source as $index => $item) {
                foreach (['line_amount', 'rounding_allocation'] as $field) {
                    Guard::check($item->getAttribute($field) === $allocated['items'][$index][$field], 'REFUND_STOCK_SALE');
                }
                Guard::check(BigDecimal::of($item->exact_amount)->isEqualTo($allocated['items'][$index]['exact_amount']), 'REFUND_STOCK_SALE');
            }
            $qty = $qty->plus(Quantity::of($group->total_qty));
            $amount = $amount->plus(Money::of($group->confirmed_amount));
        }
        Guard::check(count($states) === count($items) && $qty->toString() === $sale->total_qty && $amount->toString() === $sale->total_amount, 'REFUND_STOCK_SALE');

        return $states;
    }

    /** Prove the original stock claim too; the B14 adapter proves its immutable
     * checkout graph without reading current B16 obligation progression.
     *
     * @param  list<SaleItem>  $items
     * @return array<string,mixed>
     */
    private function originalSale(Sale $sale, array $items, string $connection, bool $lock): array
    {
        $events = StockEvent::on($connection)->where('source_document_type', 'SALE')->where('source_document_id', $sale->id)
            ->orderBy('id')->when($lock, fn ($q) => $q->lockForUpdate())->get();
        Guard::check($events->count() === 1, 'REFUND_STOCK_SALE');
        $event = $events->sole();
        Guard::check($event->type === 'SALE' && $event->actor_id === $sale->seller_id, 'REFUND_STOCK_SALE');
        $expectedMovements = [];
        foreach ($items as $item) {
            $key = $item->lot_id.'|SELLABLE';
            $expectedMovements[$key] = Quantity::of($expectedMovements[$key] ?? '0')->minus(Quantity::of($item->qty))->toString();
        }
        $actual = [];
        foreach ($event->movements()->orderBy('line_no')->when($lock, fn ($q) => $q->lockForUpdate())->get() as $index => $row) {
            $this->location($row->location_id, $sale->site_id, $connection);
            Guard::check($row->line_no === $index + 1 && $row->event_type === 'SALE' && $row->location_type === 'SITE'
                && $row->site_id === $sale->site_id && $row->shift_id === $sale->shift_id && $row->business_period_id === $sale->business_period_id
                && $row->condition === 'SELLABLE' && Quantity::of($row->qty_delta)->isNegative(), 'REFUND_STOCK_SALE');
            $key = $row->lot_id.'|'.$row->condition;
            $actual[$key] = Quantity::of($actual[$key] ?? '0')->plus(Quantity::of($row->qty_delta))->toString();
        }
        ksort($actual, SORT_STRING);
        ksort($expectedMovements, SORT_STRING);
        Guard::check($actual === $expectedMovements, 'REFUND_STOCK_SALE');
        $requests = RequestResult::on($connection)->where('operation', 'sales.post')->where('result_reference', $sale->id)
            ->orderBy('id')->when($lock, fn ($q) => $q->lockForUpdate())->get();
        Guard::check($requests->count() === 1, 'REFUND_STOCK_SALE_CLAIM');
        $request = $requests->sole();
        Guard::check($request->posted_at !== null && $request->site_id === $sale->site_id && $request->actor_user_id === $sale->seller_id
            && is_array($request->result_payload) && preg_match('/\A[a-f0-9]{64}\z/D', $request->payload_hash) === 1
            && $event->idempotency_key === hash('sha256', 'SALE|'.$request->request_key), 'REFUND_STOCK_SALE_CLAIM');
        $result = ['document_id' => $sale->id, 'status' => 'POSTED', 'version' => 1, 'total_qty' => $sale->total_qty,
            'total_amount' => $sale->total_amount, 'shift_id' => $sale->shift_id, 'business_period_id' => $sale->business_period_id,
            'posted_at' => $sale->posted_at->utc()->format('Y-m-d\TH:i:s.u\Z'), 'stock_event_id' => $event->id];
        $snapshots = SaleSettlementSnapshot::on($connection)->where('sale_id', $sale->id)->orderBy('id')->when($lock, fn ($q) => $q->lockForUpdate())->get();
        $shift = Shift::on($connection)->find($sale->shift_id);
        Guard::check($shift !== null && $shift->site_id === $sale->site_id && $shift->business_period_id === $sale->business_period_id
            && in_array($shift->operating_mode, ['STOCK_ONLY', 'STOCK_AND_CASH'], true)
            && $snapshots->count() === ($shift->operating_mode === 'STOCK_AND_CASH' ? 1 : 0), 'REFUND_STOCK_SALE_CLAIM');
        if ($snapshots->isNotEmpty()) {
            $snapshot = $snapshots->sole();
            Guard::check($snapshot->request_result_id === $request->id, 'REFUND_STOCK_SALE_CLAIM');
            $proof = $this->payments->settlement($snapshot, 'POSTED');
            $plan = $proof['plan'];
            $receipt = $proof['receipt'];
            $result = [...$plan->toArray(), ...$result, 'snapshot_id' => $snapshot->id, 'receipt_id' => $snapshot->receipt_id,
                'receipt_kind' => $receipt?->kind, 'cash_event_id' => $receipt?->cash_event_id, 'credit_entry_id' => $snapshot->credit_entry_id,
                'debt_entry_id' => $receipt?->debt_entry_id, 'account_id' => $snapshot->account_id,
                'account_version_before' => $snapshot->account_version_before, 'account_version_after' => $snapshot->account_version_after,
                'cash_session_id' => $snapshot->cash_session_id, 'cash_session_version_before' => $snapshot->cash_session_version_before,
                'cash_session_version_after' => $snapshot->cash_session_version_after, 'payment_status' => $plan->paymentStatusAtCheckout];
            unset($result['operation']);
        }
        Guard::check(Guard::same($result, $request->result_payload), 'REFUND_STOCK_SALE_CLAIM');

        return ['event' => $event->getAttributes(), 'movements' => $this->eventRows($event, $lock),
            'claim' => $request->only(['id', 'operation', 'request_key', 'actor_user_id', 'site_id', 'payload_hash']), 'result' => $result];
    }

    /** @param list<SaleReturnLine> $lines
     * @param  array<string,array<string,mixed>>  $states
     * @return array<string,mixed>
     */
    private function returned(Sale $sale, SaleReturn $document, array $lines, array &$states, string $connection, bool $lock, ?CurrentRefundClaim $current): array
    {
        Guard::check($document->financial_status === 'PENDING_REVIEW', 'REFUND_STOCK_RETURN');
        $allocation = $this->returns->allocate(array_values($states), array_map(fn (SaleReturnLine $line): array => [
            'sale_item_id' => $line->sale_item_id, 'qty' => $line->qty, 'disposition' => $line->disposition], $lines));
        foreach ($allocation['totals'] as $field => $value) {
            Guard::check($document->getAttribute($field) === $value, 'REFUND_STOCK_RETURN');
        }
        $movements = [];
        foreach ($lines as $index => $line) {
            $expected = $allocation['items'][$index];
            foreach (['line_no', 'sale_item_id', 'lot_id', 'product_id', 'qty', 'disposition', 'condition', 'price_basis_id',
                'original_returned_qty_before', 'original_returned_qty_after', 'basis_consumed_before', 'basis_consumed_after',
                'allocated_return_amount', 'effective_return_amount', 'linked_revenue_delta'] as $field) {
                Guard::check($line->getAttribute($field) === $expected[$field], 'REFUND_STOCK_RETURN');
            }
            Guard::check($line->sale_id === $sale->id && $line->site_id === $sale->site_id
                && (($line->disposition === 'DESTROY') === ($line->waste_reason_id !== null)), 'REFUND_STOCK_RETURN');
            $this->location($line->location_id, $sale->site_id, $connection);
            $this->addMovement($movements, $line->location_id, $line->lot_id, $line->condition, $line->qty);
            $state = $states[$line->sale_item_id];
            $states[$line->sale_item_id] = $this->returns->inspect([...$state,
                'returned_qty' => $line->original_returned_qty_after,
                'returned_original_amount' => $this->returns->cumulative($state['original_qty'], $state['original_amount'], $line->original_returned_qty_after),
                'basis_consumed_qty' => $line->basis_consumed_after,
                'basis_returned_amount' => $this->returns->cumulative($state['price_basis']['eligible_qty'] ?? $state['original_qty'],
                    $state['price_basis']['target_remaining_amount'] ?? $state['original_amount'], $line->basis_consumed_after)]);
        }
        $event = $this->event($document, 'SALE_RETURN', 'SALE_RETURN', $movements, $connection, $lock);
        $waste = $this->waste($document, $lines, $connection, $lock);
        $result = ['document_id' => $document->id, 'status' => 'POSTED', 'version' => 1, 'sale_id' => $sale->id, 'site_id' => $sale->site_id,
            'shift_id' => $document->shift_id, 'business_period_id' => $document->business_period_id,
            'posted_at' => $document->posted_at->utc()->format('Y-m-d\TH:i:s.u\Z'), ...$allocation['totals'],
            'financial_status' => 'PENDING_REVIEW', 'stock_event_id' => $event->id,
            'waste_document_id' => $waste['document']['id'] ?? null, 'waste_event_id' => $waste['event']['id'] ?? null];
        $claim = $this->claim($document, 'sales.return.receive', $result, [$event, ...($waste === null ? [] : [$waste['model']])], $connection, $lock, $current);

        return ['kind' => 'RETURN', 'id' => $document->id, 'claim' => $claim, 'result' => $result,
            'event' => $event->getAttributes(), 'movements' => $this->eventRows($event, $lock),
            'waste' => $waste === null ? null : array_diff_key($waste, ['model' => true])];
    }

    /** @param list<SaleCorrectionLine> $lines
     * @param  array<string,array<string,mixed>>  $states
     * @return array<string,mixed>
     */
    private function corrected(Sale $sale, SaleCorrection $document, array $lines, array &$states, string $connection, bool $lock, ?CurrentRefundClaim $current): array
    {
        Guard::check(in_array($document->type, ['PRICE', 'VOID'], true) && $lines !== [], 'REFUND_STOCK_CORRECTION');
        $event = null;
        if ($document->type === 'PRICE') {
            $requested = array_map(fn (array $group): array => ['sale_group_id' => $group['sale_group_id'], 'new_unit_price' => $group['new_unit_price']], $document->groups_snapshot);
            $allocation = $this->prices->allocate($requested, array_values($states));
            Guard::check(Guard::same($allocation['groups'], $document->groups_snapshot) && count($lines) === count($allocation['items'])
                && $document->approved_by === $document->posted_by && $document->approved_at !== null, 'REFUND_STOCK_PRICE');
            foreach ($allocation['totals'] as $field => $value) {
                Guard::check($document->getAttribute($field) === $value, 'REFUND_STOCK_PRICE');
            }
            foreach ($lines as $index => $line) {
                $expected = $allocation['items'][$index];
                foreach (['sale_item_id', 'sale_group_id', 'lot_id', 'product_id', 'basis_version', 'previous_basis_id', 'returned_qty_at_basis',
                    'eligible_qty', 'original_returned_amount_at_basis', 'effective_remaining_before', 'target_remaining_amount', 'new_unit_price', 'amount_delta', 'rounding_allocation'] as $field) {
                    Guard::check($line->getAttribute($field) === $expected[$field], 'REFUND_STOCK_PRICE');
                }
                Guard::check($line->correction_type === 'PRICE' && $line->sale_id === $sale->id && $line->line_no === $index + 1
                    && BigDecimal::of($line->exact_amount)->isEqualTo($expected['exact_amount']), 'REFUND_STOCK_PRICE');
                $state = $states[$line->sale_item_id];
                $states[$line->sale_item_id] = $this->returns->inspect([...$state,
                    'price_basis' => ['id' => $line->id, 'basis_version' => $line->basis_version, 'returned_qty_at_basis' => $line->returned_qty_at_basis,
                        'eligible_qty' => $line->eligible_qty, 'original_returned_amount_at_basis' => $line->original_returned_amount_at_basis,
                        'target_remaining_amount' => $line->target_remaining_amount], 'basis_consumed_qty' => '0.000', 'basis_returned_amount' => '0']);
            }
        } else {
            Guard::check($document->shift_id === $sale->shift_id && $document->business_period_id === $sale->business_period_id
                && $document->confirmed_not_delivered === true && count($lines) === count($states), 'REFUND_STOCK_VOID');
            $remaining = Money::of('0');
            $movements = [];
            $seen = [];
            foreach ($lines as $index => $line) {
                $state = $states[$line->sale_item_id] ?? null;
                Guard::check($state !== null && ! isset($seen[$line->sale_item_id]) && $state['returned_qty'] === '0.000'
                    && $line->correction_type === 'VOID' && $line->sale_id === $sale->id && $line->line_no === $index + 1
                    && $line->sale_group_id === $state['sale_group_id'] && $line->lot_id === $state['lot_id'] && $line->product_id === $state['product_id']
                    && $line->qty === $state['original_qty'] && $line->allocated_original_amount === $state['original_amount']
                    && $line->effective_void_amount === $state['effective_remaining_amount'] && $line->price_basis_id === ($state['price_basis']['id'] ?? null)
                    && Money::of($line->allocated_original_amount)->minus(Money::of($line->effective_void_amount))->toString() === $line->linked_void_delta, 'REFUND_STOCK_VOID');
                $seen[$line->sale_item_id] = true;
                $remaining = $remaining->plus(Money::of($line->effective_void_amount));
                $location = StockLocation::on($connection)->where('type', 'SITE')->where('site_id', $sale->site_id)->sole();
                $this->addMovement($movements, $location->id, $line->lot_id, 'SELLABLE', $line->qty);
            }
            Guard::check($document->affected_qty === $sale->total_qty && $document->base_void_amount === $sale->total_amount
                && $document->effective_void_amount === $remaining->toString() && $document->total_revenue_delta === $remaining->negated()->toString()
                && $document->linked_void_delta === Money::of($sale->total_amount)->minus($remaining)->toString(), 'REFUND_STOCK_VOID');
            $event = $this->event($document, 'SALE_VOID', 'SALE_CORRECTION', $movements, $connection, $lock);
        }
        $result = ['document_id' => $document->id, 'type' => $document->type, 'status' => 'POSTED', 'version' => 1, 'sale_id' => $sale->id,
            'site_id' => $sale->site_id, 'shift_id' => $document->shift_id, 'business_period_id' => $document->business_period_id,
            'posted_at' => $document->posted_at->utc()->format('Y-m-d\TH:i:s.u\Z'), 'affected_qty' => $document->affected_qty,
            'total_revenue_delta' => $document->total_revenue_delta, 'base_void_amount' => $document->base_void_amount,
            'effective_void_amount' => $document->effective_void_amount, 'linked_void_delta' => $document->linked_void_delta, 'stock_event_id' => $event?->id];
        $claim = $this->claim($document, $document->type === 'VOID' ? 'sales.void' : 'sales.price-correction.post', $result,
            $event === null ? [] : [$event], $connection, $lock, $current);

        return ['kind' => $document->type, 'id' => $document->id, 'claim' => $claim, 'result' => $result,
            'event' => $event?->getAttributes(), 'movements' => $event === null ? [] : $this->eventRows($event, $lock)];
    }

    /** @param list<SaleReturnLine> $lines
     * @return array<string,mixed>|null
     */
    private function waste(SaleReturn $source, array $lines, string $connection, bool $lock): ?array
    {
        $destroyed = array_values(array_filter($lines, fn (SaleReturnLine $line): bool => $line->disposition === 'DESTROY'));
        $documents = WasteDocument::on($connection)->where('sale_return_id', $source->id)->orderBy('id')->when($lock, fn ($q) => $q->lockForUpdate())->get();
        Guard::check($documents->count() === ($destroyed === [] ? 0 : 1), 'REFUND_STOCK_WASTE');
        if ($destroyed === []) {
            return null;
        }
        $document = $documents->sole();
        Guard::check($document->status === 'POSTED' && $document->version === 1 && $document->sale_return_version === 1
            && $document->site_id === $source->site_id && $document->shift_id === $source->shift_id
            && $document->business_period_id === $source->business_period_id && $document->posted_by === $source->posted_by
            && $document->created_by === $source->posted_by && $document->stock_count_id === null, 'REFUND_STOCK_WASTE');
        $rows = $document->lines()->orderBy('line_no')->when($lock, fn ($q) => $q->lockForUpdate())->get();
        Guard::check($rows->count() === count($destroyed), 'REFUND_STOCK_WASTE');
        $qty = Quantity::of('0');
        $movements = [];
        $after = [];
        foreach ($rows as $index => $row) {
            $original = $destroyed[$index];
            Guard::check($row->sale_return_line_id === $original->id && $row->site_id === $original->site_id
                && $row->location_id === $original->location_id && $row->lot_id === $original->lot_id && $row->product_id === $original->product_id
                && $row->condition === 'HOLD' && $row->qty === $original->qty && $row->reason_id === $original->waste_reason_id
                && $row->notes === $original->notes && $row->stock_count_line_id === null && $row->line_no === $index + 1
                && Quantity::of($row->before_qty)->minus(Quantity::of($row->qty))->toString() === $row->after_qty, 'REFUND_STOCK_WASTE');
            $key = $row->location_id.'|'.$row->lot_id;
            Guard::check(! isset($after[$key]) || $after[$key] === $row->before_qty, 'REFUND_STOCK_WASTE');
            $after[$key] = $row->after_qty;
            $qty = $qty->plus(Quantity::of($row->qty));
            $this->addMovement($movements, $row->location_id, $row->lot_id, 'HOLD', Quantity::of($row->qty)->negated()->toString());
        }
        Guard::check($qty->toString() === $document->total_qty, 'REFUND_STOCK_WASTE');
        $event = $this->event($source, 'WASTE', 'SALE_RETURN_WASTE', $movements, $connection, $lock, $document->id);

        return ['document' => $document->getAttributes(), 'lines' => $rows->map(fn (Model $row): array => $row->getAttributes())->all(),
            'event' => $event->getAttributes(), 'movements' => $this->eventRows($event, $lock), 'model' => $event];
    }

    /** @param array<string,string> $expected */
    private function event(SaleReturn|SaleCorrection $source, string $type, string $sourceType, array $expected, string $connection, bool $lock, ?string $documentId = null): StockEvent
    {
        $events = StockEvent::on($connection)->where('source_document_type', $sourceType)->where('source_document_id', $documentId ?? $source->id)
            ->orderBy('id')->when($lock, fn ($q) => $q->lockForUpdate())->get();
        Guard::check($events->count() === 1, 'REFUND_STOCK_EVENT');
        $event = $events->sole();
        Guard::check($event->type === $type && $event->actor_id === $source->posted_by, 'REFUND_STOCK_EVENT');
        $actual = [];
        foreach ($event->movements()->orderBy('line_no')->when($lock, fn ($q) => $q->lockForUpdate())->get() as $index => $row) {
            $this->location($row->location_id, $source->site_id, $connection);
            $key = $row->location_id.'|'.$row->lot_id.'|'.$row->condition;
            Guard::check($row->line_no === $index + 1 && ! isset($actual[$key]) && $row->event_type === $type && $row->location_type === 'SITE'
                && $row->site_id === $source->site_id && $row->shift_id === $source->shift_id && $row->business_period_id === $source->business_period_id,
                'REFUND_STOCK_EVENT');
            $actual[$key] = $row->qty_delta;
        }
        ksort($actual, SORT_STRING);
        ksort($expected, SORT_STRING);
        Guard::check($expected !== [] && $actual === $expected, 'REFUND_STOCK_EVENT');

        return $event;
    }

    /** @param array<string,mixed> $result
     * @param  list<StockEvent>  $events
     * @return array<string,mixed>
     */
    private function claim(SaleReturn|SaleCorrection $source, string $operation, array $result, array $events, string $connection, bool $lock, ?CurrentRefundClaim $current): array
    {
        $ownsCurrent = $current !== null && $current->row['operation'] === $operation && $events !== [];
        if ($ownsCurrent) {
            $key = hash('sha256', $operation.'|'.$current->row['request_key'].'|'.$source->id);
            foreach ($events as $event) {
                $ownsCurrent = $ownsCurrent && $event->idempotency_key === hash('sha256', $event->type.'|'.$key);
            }
        }
        $query = RequestResult::on($connection)->where('operation', $operation)->where('site_id', $source->site_id)
            ->where('actor_user_id', $source->posted_by)->where(fn ($q) => $q->where('result_reference', $source->id)
            ->when($ownsCurrent, fn ($q) => $q->orWhere('id', $current->row['id'])));
        $requests = $query->orderBy('id')->when($lock, fn ($q) => $q->lockForUpdate())->get();
        Guard::check($requests->count() === 1, 'REFUND_STOCK_CLAIM');
        $request = $requests->sole();
        $raw = $request->getAttributes();
        $raw['result_payload'] = $request->result_payload;
        Guard::check(preg_match('/\A[a-f0-9]{64}\z/D', $request->payload_hash) === 1, 'REFUND_STOCK_CLAIM');
        $sourceRow = ['site_id' => $source->site_id, 'request_result_id' => $request->id];
        $pending = $current !== null && in_array($operation, ['sales.return.receive', 'sales.void'], true)
            && $current->permits($raw, $sourceRow, 'request_result_id', $operation, $source->posted_by);
        if (! $pending) {
            Guard::check($request->posted_at !== null && $request->result_reference === $source->id && is_array($request->result_payload), 'REFUND_STOCK_CLAIM');
            $expected = $result;
            $resolution = ReturnFinancialResolution::on($connection)->where('source_kind', $source instanceof SaleReturn ? 'RETURN' : 'VOID')
                ->where('source_id', $source->id)->where('site_id', $source->site_id)->where('create_request_result_id', $request->id)
                ->when($lock, fn ($q) => $q->lockForUpdate())->first();
            if ($resolution !== null) {
                $expected['financial_resolution_id'] = $resolution->id;
                if ($resolution->settlement_policy === 'DEBT_FIRST') {
                    $expected['settlement'] = SaleReturnFinancialService::settlementPayload($resolution);
                }
            }
            Guard::check(Guard::same($request->result_payload, $expected), 'REFUND_STOCK_CLAIM');
        }
        foreach ($events as $event) {
            $stockKey = hash('sha256', $operation.'|'.$request->request_key.'|'.$source->id);
            Guard::check($event->idempotency_key === hash('sha256', $event->type.'|'.$stockKey), 'REFUND_STOCK_CLAIM');
        }

        // Completion state and the AUTO backlink are deliberately excluded:
        // registration sees the same immutable facts before and after commit.
        return $request->only(['id', 'operation', 'request_key', 'actor_user_id', 'site_id', 'payload_hash']);
    }

    private function location(string $id, string $site, string $connection): void
    {
        Guard::check(StockLocation::on($connection)->whereKey($id)->where('type', 'SITE')->where('site_id', $site)->exists(), 'REFUND_STOCK_LOCATION');
    }

    /** @param array<string,string> $rows */
    private function addMovement(array &$rows, string $location, string $lot, string $condition, string $qty): void
    {
        $key = $location.'|'.$lot.'|'.$condition;
        $rows[$key] = Quantity::of($rows[$key] ?? '0')->plus(Quantity::of($qty))->toString();
    }

    /** @return list<array<string,mixed>> */
    private function eventRows(StockEvent $event, bool $lock): array
    {
        return array_values($event->movements()->orderBy('line_no')->when($lock, fn ($q) => $q->lockForUpdate())->get()
            ->map(fn (Model $row): array => $row->getAttributes())->all());
    }
}
