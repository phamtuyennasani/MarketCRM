<?php

declare(strict_types=1);

namespace App\Modules\Sales;

use App\Models\Sale;
use App\Models\SaleCorrection;
use App\Models\SaleCorrectionLine;
use App\Models\SaleReturn;
use App\Models\SaleReturnLine;
use App\Models\Shift;
use App\Models\StockBalance;
use App\Models\User;
use App\Models\WasteDocument;
use App\Models\WasteDocumentLine;
use App\Modules\Audit\AuditWriter;
use App\Modules\Inventory\Actions\PostStockEvent;
use App\Modules\Inventory\Services\StockMutationLocks;
use App\Modules\Payments\Contracts\SaleReturnFinancialBridge;
use App\Modules\Sales\Attachments\SaleReturnAttachments;
use App\Modules\Sales\Data\SaleCorrectionData;
use App\Modules\Sales\Services\SaleCorrectionPreparation;
use App\Modules\Sales\Services\SaleCorrectionToken;
use App\Support\Clock\Clock;
use App\Support\Commands\CommandContext;
use App\Support\Commands\CommandRunner;
use App\Support\Decimal\Money;
use App\Support\Decimal\Quantity;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use OverflowException;

final class SaleCorrectionCommands
{
    public function __construct(private CommandRunner $commands, private SaleCorrectionPreparation $preparation,
        private SaleCorrectionToken $tokens, private SalesAccess $reads, private StockMutationLocks $locks,
        private PostStockEvent $stock, private SaleReturnAttachments $attachments, private AuditWriter $audit, private Clock $clock,
        private SaleReturnFinancialBridge $finances) {}

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function handle(User $actor, string $saleId, string $key, array $input, string $kind): array
    {
        Validator::make(['sale_id' => $saleId], ['sale_id' => ['required', 'uuid']])->validate();
        $data = SaleCorrectionData::from($input, $kind, posting: true);
        $sale = Sale::query()->findOrFail($saleId);
        if ($sale->site_id !== $data['site_id']) {
            $this->reads->sale($actor, $sale);
            throw ValidationException::withMessages(['site_id' => 'Chỉ xử lý tại điểm bán gốc.']);
        }
        $operation = match ($kind) {
            'VOID' => 'sales.void', 'RETURN' => 'sales.return.receive', 'PRICE' => 'sales.price-correction.post',
            default => throw new \InvalidArgumentException('Unsupported sale correction.'),
        };
        $context = new CommandContext($actor->id, $operation, $key, $sale->site_id);

        return $this->commands->run($context, ['sale_id' => $saleId, 'data' => $data], function () use ($actor, $saleId, $data, $kind, $context): array {
            $prepared = $this->preparation->prepare($actor, $saleId, $kind, $data, lock: true);
            if ($kind !== 'VOID') {
                $this->tokens->confirm($actor, $saleId, $kind, $data, $prepared['snapshot']);
            }
            try {
                $result = $kind === 'RETURN'
                    ? $this->receive($actor, $prepared['sale'], $prepared['shift'], $data, $prepared['state'], $prepared['allocation'], $context)
                    : $this->correct($actor, $prepared['sale'], $prepared['shift'], $data, $kind, $prepared['state'], $prepared['allocation'], $context);
            } catch (OverflowException) {
                throw ValidationException::withMessages(['lines' => 'Tổng lượng hoặc tiền vượt giới hạn lưu. Không có phát sinh nào được ghi.']);
            }
            if (in_array($kind, ['RETURN', 'VOID'], true)) {
                $financialResult = $this->finances->register(
                    $actor,
                    $prepared['shift'],
                    $kind,
                    $result['document_id'],
                    $data['reason'],
                    $context,
                    $kind === 'RETURN' ? ($data['recipient_reference'] ?? null) : null,
                );
                if ($financialResult !== null) {
                    $result = [...$result, ...$financialResult];
                }
            }
            $this->audit->record($context, $context->operation.'.posted', after: $result, documentId: $result['document_id']);

            return $result;
        }, function (array $result) use ($actor, $kind, $context): void {
            $document = $kind === 'RETURN' ? SaleReturn::query()->whereKey($result['document_id'])->firstOrFail()
                : SaleCorrection::query()->whereKey($result['document_id'])->firstOrFail();
            $this->reads->site($actor, $document->site_id);
            $this->finances->authorizeResult($actor, $result, $context);
        });
    }

    /** @param array<string, mixed> $data
     * @param  array<string, mixed>  $state
     * @param  array<string, mixed>  $allocation
     * @return array<string, mixed>
     */
    private function correct(User $actor, Sale $sale, Shift $shift, array $data, string $kind, array $state, array $allocation, CommandContext $context): array
    {
        $now = $this->clock->now();
        $base = $kind === 'VOID' ? $sale->total_amount : null;
        $effective = $kind === 'VOID' ? $state['remaining_amount'] : null;
        $linked = $kind === 'VOID' ? Money::of($base)->minus(Money::of($effective))->toString() : null;
        $document = SaleCorrection::query()->create(['code' => $this->code($kind === 'VOID' ? 'DB' : 'SG'), 'sale_id' => $sale->id,
            'site_id' => $shift->site_id, 'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id,
            'type' => $kind, 'status' => 'POSTED', 'version' => 1, 'created_by' => $actor->id, 'posted_by' => $actor->id, 'posted_at' => $now,
            'approved_by' => $kind === 'PRICE' ? $actor->id : null, 'approved_at' => $kind === 'PRICE' ? $now : null,
            'reason' => $data['reason'], 'notes' => $data['notes'], 'source_fingerprint' => $state['source_fingerprint'],
            'groups_snapshot' => $allocation['groups'] ?? [], 'confirmed_not_delivered' => $kind === 'VOID' ? true : null,
            'affected_qty' => $kind === 'VOID' ? $sale->total_qty : $allocation['totals']['affected_qty'],
            'total_revenue_delta' => $kind === 'VOID' ? Money::of($effective)->negated()->toString() : $allocation['totals']['total_revenue_delta'],
            'base_void_amount' => $base, 'effective_void_amount' => $effective, 'linked_void_delta' => $linked]);
        $items = $kind === 'VOID' ? $state['items'] : $allocation['items'];
        foreach ($items as $index => $item) {
            $row = ['sale_correction_id' => $document->id, 'correction_type' => $kind, 'sale_id' => $sale->id,
                'sale_group_id' => $item['sale_group_id'], 'sale_item_id' => $item['sale_item_id'], 'lot_id' => $item['lot_id'], 'product_id' => $item['product_id'], 'line_no' => $index + 1];
            if ($kind === 'VOID') {
                $row += ['qty' => $item['original_qty'], 'allocated_original_amount' => $item['original_amount'],
                    'effective_void_amount' => $item['effective_remaining_amount'],
                    'linked_void_delta' => Money::of($item['original_amount'])->minus(Money::of($item['effective_remaining_amount']))->toString(),
                    'price_basis_id' => $item['price_basis']['id'] ?? null];
            } else {
                $row += array_intersect_key($item, array_flip(['basis_version', 'previous_basis_id', 'returned_qty_at_basis', 'eligible_qty',
                    'original_returned_amount_at_basis', 'effective_remaining_before', 'target_remaining_amount', 'new_unit_price', 'amount_delta', 'exact_amount', 'rounding_allocation']));
            }
            SaleCorrectionLine::query()->create($row);
        }
        $eventId = null;
        if ($kind === 'VOID') {
            $stock = $this->locks->stock($shift, array_column($items, 'lot_id'), ['SELLABLE']);
            $rows = array_values(array_map(fn (array $item): array => ['lot_id' => $item['lot_id'], 'condition' => 'SELLABLE', 'qty' => $item['original_qty']], $items));
            $eventId = $this->stock->post($actor, 'SALE_VOID', 'SALE_CORRECTION', $document->id, $this->stockKey($context, $document->id),
                $this->movements($shift, $stock['location']->id, $rows))->id;
        }

        return ['document_id' => $document->id, 'type' => $kind, 'status' => 'POSTED', 'version' => 1, 'sale_id' => $sale->id,
            'site_id' => $shift->site_id, 'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id,
            'posted_at' => $now->format('Y-m-d\TH:i:s.u\Z'), 'affected_qty' => $document->affected_qty,
            'total_revenue_delta' => $document->total_revenue_delta, 'base_void_amount' => $base, 'effective_void_amount' => $effective,
            'linked_void_delta' => $linked, 'stock_event_id' => $eventId];
    }

    /** @param array<string, mixed> $data
     * @param  array<string, mixed>  $state
     * @param  array<string, mixed>  $allocation
     * @return array<string, mixed>
     */
    private function receive(User $actor, Sale $sale, Shift $shift, array $data, array $state, array $allocation, CommandContext $context): array
    {
        $now = $this->clock->now();
        $document = SaleReturn::query()->create(['code' => $this->code('TH'), 'sale_id' => $sale->id,
            'site_id' => $shift->site_id, 'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id,
            'status' => 'POSTING', 'version' => 1, 'created_by' => $actor->id, 'posted_by' => $actor->id, 'posted_at' => $now,
            'reason' => $data['reason'], 'notes' => $data['notes'], 'attachment_ids' => $data['attachment_ids'],
            'source_fingerprint' => $state['source_fingerprint'], 'financial_status' => 'PENDING_REVIEW', ...$allocation['totals']]);
        $this->attachments->claim($actor, $shift->site_id, $data['attachment_ids'], $document->id);
        $stock = $this->locks->stock($shift, array_column($allocation['items'], 'lot_id'), ['SELLABLE', 'HOLD']);
        $returnRows = [];
        foreach ($allocation['items'] as $item) {
            $input = $data['lines'][$item['input_index']];
            $row = array_intersect_key($item, array_flip(['line_no', 'sale_item_id', 'lot_id', 'product_id', 'qty', 'disposition', 'condition',
                'price_basis_id', 'original_returned_qty_before', 'original_returned_qty_after', 'basis_consumed_before', 'basis_consumed_after',
                'allocated_return_amount', 'effective_return_amount', 'linked_revenue_delta']));
            $returnRows[] = SaleReturnLine::query()->create([...$row, 'sale_return_id' => $document->id, 'sale_id' => $sale->id,
                'site_id' => $shift->site_id, 'location_id' => $stock['location']->id, 'waste_reason_id' => $input['waste_reason_id'], 'notes' => $input['notes']]);
        }
        $event = $this->stock->post($actor, 'SALE_RETURN', 'SALE_RETURN', $document->id, $this->stockKey($context, $document->id),
            $this->movements($shift, $stock['location']->id, $allocation['items']));
        $wasteRows = array_values(array_filter($returnRows, fn (SaleReturnLine $line): bool => $line->disposition === 'DESTROY'));
        $waste = null;
        $wasteEventId = null;
        if ($wasteRows !== []) {
            $total = Quantity::of('0');
            foreach ($wasteRows as $line) {
                $total = $total->plus(Quantity::of($line->qty));
            }
            $waste = WasteDocument::query()->create(['code' => $document->code.'-HH', 'site_id' => $shift->site_id, 'shift_id' => $shift->id,
                'business_period_id' => $shift->business_period_id, 'status' => 'POSTED', 'version' => 1, 'created_by' => $actor->id,
                'posted_by' => $actor->id, 'posted_at' => $now, 'total_qty' => $total->toString(), 'sale_return_id' => $document->id,
                'sale_return_version' => $document->version, 'stock_count_id' => null, 'stock_count_version' => null,
                'attachment_ids' => [], 'notes' => 'Hủy ngay hàng nhận trả '.$document->code]);
            $quantities = [];
            $movements = [];
            foreach ($wasteRows as $index => $line) {
                $key = $line->lot_id.'|HOLD';
                if (! isset($quantities[$key])) {
                    $balance = StockBalance::query()->where('location_id', $line->location_id)->where('lot_id', $line->lot_id)->where('condition', 'HOLD')->lockForUpdate()->firstOrFail();
                    $quantities[$key] = Quantity::of($balance->qty);
                }
                $before = $quantities[$key];
                $after = $before->minus(Quantity::of($line->qty));
                WasteDocumentLine::query()->create(['waste_document_id' => $waste->id, 'sale_return_line_id' => $line->id,
                    'site_id' => $shift->site_id, 'location_id' => $line->location_id, 'lot_id' => $line->lot_id, 'product_id' => $line->product_id,
                    'line_no' => $index + 1, 'condition' => 'HOLD', 'qty' => $line->qty, 'before_qty' => $before->toString(), 'after_qty' => $after->toString(),
                    'reason_id' => $line->waste_reason_id, 'stock_count_line_id' => null, 'notes' => $line->notes]);
                $quantities[$key] = $after;
                $movements[] = ['lot_id' => $line->lot_id, 'condition' => 'HOLD', 'qty' => $line->qty];
            }
            $wasteEventId = $this->stock->post($actor, 'WASTE', 'SALE_RETURN_WASTE', $waste->id, $this->stockKey($context, $document->id),
                $this->movements($shift, $stock['location']->id, $movements, negative: true))->id;
        }
        $document->status = 'POSTED';
        $document->save();

        return ['document_id' => $document->id, 'status' => 'POSTED', 'version' => 1, 'sale_id' => $sale->id, 'site_id' => $shift->site_id,
            'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id, 'posted_at' => $now->format('Y-m-d\TH:i:s.u\Z'),
            ...$allocation['totals'], 'financial_status' => 'PENDING_REVIEW', 'stock_event_id' => $event->id,
            'waste_document_id' => $waste?->id, 'waste_event_id' => $wasteEventId];
    }

    /** Aggregate identical stock buckets while retaining each fragment/reason in its document.
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function movements(Shift $shift, string $locationId, array $rows, bool $negative = false): array
    {
        $quantities = [];
        foreach ($rows as $row) {
            $key = $row['lot_id'].'|'.$row['condition'];
            $quantities[$key] = ['lot_id' => $row['lot_id'], 'condition' => $row['condition'],
                'qty' => Quantity::of($quantities[$key]['qty'] ?? '0')->plus(Quantity::of($row['qty']))->toString()];
        }
        ksort($quantities, SORT_STRING);

        return array_values(array_map(fn (array $row): array => ['site_id' => $shift->site_id, 'location_id' => $locationId,
            'lot_id' => $row['lot_id'], 'condition' => $row['condition'], 'qty_delta' => $negative ? Quantity::of($row['qty'])->negated()->toString() : $row['qty'],
            'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id], $quantities));
    }

    private function stockKey(CommandContext $context, string $sourceId): string
    {
        return hash('sha256', $context->operation.'|'.$context->requestKey.'|'.$sourceId);
    }

    private function code(string $prefix): string
    {
        return $prefix.'-'.$this->clock->now()->setTimezone(new \DateTimeZone('Asia/Ho_Chi_Minh'))->format('Ymd').'-'.strtoupper(substr((string) Str::uuid(), -12));
    }
}
