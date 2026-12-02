<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Sources;

use App\Models\Sale;
use App\Models\SaleCorrection;
use App\Models\SaleReturn;
use App\Models\StockLocation;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Sales\Services\SaleCorrectionState;
use App\Support\Decimal\Money;
use App\Support\Decimal\Quantity;
use App\Support\Errors\DomainError;

final class SaleVoidStockSourceResolver implements StockSourceResolver
{
    public function __construct(private Access $access, private SaleCorrectionState $history) {}

    public function siteIds(string $documentId): array
    {
        return [SaleCorrection::query()->findOrFail($documentId)->site_id];
    }

    public function authorize(User $actor, string $type, string $documentId, array $lines): void
    {
        $scope = SaleCorrection::query()->findOrFail($documentId);
        $sale = Sale::query()->whereKey($scope->sale_id)->lockForUpdate()->firstOrFail();
        $correction = SaleCorrection::query()->whereKey($documentId)->lockForUpdate()->firstOrFail();
        $this->access->authorize($actor, 'sales.view', $correction->site_id);
        $this->access->authorize($actor, 'sales.reverse', $correction->site_id);
        if ($type !== 'SALE_VOID' || $correction->type !== 'VOID' || $correction->status !== 'POSTED'
            || $correction->posted_by !== $actor->id || $correction->confirmed_not_delivered !== true
            || $sale->status !== 'POSTED' || $correction->sale_id !== $sale->id || $correction->site_id !== $sale->site_id
            || $correction->shift_id !== $sale->shift_id || $correction->business_period_id !== $sale->business_period_id
            || SaleReturn::query()->where('sale_id', $sale->id)->where('status', 'POSTED')->exists()) {
            throw new DomainError('SALE_VOID_SOURCE_NOT_POSTED', 'Đảo kho chỉ dùng chứng từ đảo toàn bộ đơn chưa giao trong đúng ca bán.');
        }
        $items = $sale->items()->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $sourceLines = $correction->lines()->orderBy('line_no')->lockForUpdate()->get();
        $seen = [];
        $expected = [];
        $total = Quantity::of('0');
        $base = Money::of('0');
        $net = Money::of('0');
        $linked = Money::of('0');
        if ($items->isEmpty() || $sourceLines->count() !== $items->count()) {
            throw $this->mismatch();
        }
        $state = $this->history->read($sale, true, $correction->id);
        if ($state['is_voided'] || $state['returned_qty'] !== '0.000'
            || ! hash_equals($state['source_fingerprint'], $correction->source_fingerprint)) {
            throw $this->mismatch();
        }
        $effectiveItems = array_column($state['items'], null, 'sale_item_id');
        foreach ($sourceLines as $line) {
            $item = $items->get($line->sale_item_id);
            $effective = $effectiveItems[$line->sale_item_id] ?? null;
            if (! $item || isset($seen[$item->id]) || $line->correction_type !== 'VOID' || $line->sale_id !== $sale->id
                || $line->sale_group_id !== $item->sale_group_id || $line->lot_id !== $item->lot_id || $line->product_id !== $item->product_id
                || $line->qty !== $item->qty || $line->allocated_original_amount !== $item->line_amount || $effective === null
                || $line->effective_void_amount !== $effective['effective_remaining_amount']
                || $line->price_basis_id !== ($effective['price_basis']['id'] ?? null)
                || Money::of($line->effective_void_amount)->isNegative()
                || Money::of($line->allocated_original_amount)->minus(Money::of($line->effective_void_amount))->toString() !== $line->linked_void_delta) {
                throw $this->mismatch();
            }
            $seen[$item->id] = true;
            $key = $item->lot_id.'|SELLABLE';
            $expected[$key] = Quantity::of($expected[$key] ?? '0')->plus(Quantity::of($line->qty))->toString();
            $total = $total->plus(Quantity::of($line->qty));
            $base = $base->plus(Money::of($line->allocated_original_amount));
            $net = $net->plus(Money::of($line->effective_void_amount));
            $linked = $linked->plus(Money::of($line->linked_void_delta));
        }
        if ($total->toString() !== $sale->total_qty || $total->toString() !== $correction->affected_qty
            || $base->toString() !== $sale->total_amount || $base->toString() !== $correction->base_void_amount
            || $net->toString() !== $correction->effective_void_amount || $net->negated()->toString() !== $correction->total_revenue_delta
            || $linked->toString() !== $correction->linked_void_delta) {
            throw $this->mismatch();
        }
        $actual = [];
        foreach ($lines as $line) {
            $key = $line['lot_id'].'|'.$line['condition'];
            if ($line['site_id'] !== $correction->site_id || $line['shift_id'] !== $correction->shift_id
                || $line['business_period_id'] !== $correction->business_period_id || $line['condition'] !== 'SELLABLE' || isset($actual[$key])
                || ! StockLocation::query()->whereKey($line['location_id'])->where('type', 'SITE')->where('site_id', $correction->site_id)->exists()) {
                throw $this->mismatch();
            }
            $actual[$key] = Quantity::of($line['qty_delta'])->toString();
        }
        ksort($expected);
        ksort($actual);
        if ($expected !== $actual) {
            throw $this->mismatch();
        }
    }

    private function mismatch(): DomainError
    {
        return new DomainError('STOCK_SOURCE_LINES_MISMATCH', 'Đảo kho phải hoàn đúng toàn bộ dòng lô và tổng của đơn bán gốc.');
    }
}
