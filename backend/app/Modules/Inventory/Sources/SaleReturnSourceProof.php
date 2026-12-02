<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Sources;

use App\Models\Lot;
use App\Models\Sale;
use App\Models\SaleCorrection;
use App\Models\SaleReturn;
use App\Models\SaleReturnLine;
use App\Models\StockLocation;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Sales\Services\AllocateReturnAmount;
use App\Modules\Sales\Services\SaleCorrectionState;
use App\Support\Decimal\Money;
use App\Support\Decimal\Quantity;
use App\Support\Errors\DomainError;
use Illuminate\Database\Eloquent\Collection;

final class SaleReturnSourceProof
{
    public function __construct(private Access $access, private SaleCorrectionState $history, private AllocateReturnAmount $amounts) {}

    /** @return array{SaleReturn, Collection<int, SaleReturnLine>} */
    public function lock(User $actor, string $returnId): array
    {
        $scope = SaleReturn::query()->findOrFail($returnId);
        $sale = Sale::query()->whereKey($scope->sale_id)->lockForUpdate()->firstOrFail();
        $return = SaleReturn::query()->whereKey($returnId)->lockForUpdate()->firstOrFail();
        $this->access->authorize($actor, 'sales.view', $return->site_id);
        $this->access->authorize($actor, 'sales.return', $return->site_id);
        if ($return->status !== 'POSTING' || $return->posted_by !== $actor->id
            || $return->sale_id !== $sale->id || $return->site_id !== $sale->site_id || $sale->status !== 'POSTED'
            || SaleCorrection::query()->where('sale_id', $sale->id)->where('type', 'VOID')->where('status', 'POSTED')->exists()) {
            throw new DomainError('SALE_RETURN_SOURCE_NOT_POSTING', 'Nguồn trả phải đang được nhận bởi người xác nhận, từ đơn chưa đảo.');
        }
        $items = $sale->items()->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $previousIds = SaleReturn::query()->where('sale_id', $sale->id)->where('status', 'POSTED')->whereKeyNot($return->id)
            ->orderBy('id')->lockForUpdate()->pluck('id');
        $returned = [];
        foreach (SaleReturnLine::query()->whereIn('sale_return_id', $previousIds)->orderBy('id')->lockForUpdate()->get() as $previous) {
            $returned[$previous->sale_item_id] = Quantity::of($returned[$previous->sale_item_id] ?? '0')->plus(Quantity::of($previous->qty))->toString();
        }
        $lines = $return->lines()->orderBy('line_no')->lockForUpdate()->get();
        $seen = [];
        $qtyTotal = Quantity::of('0');
        $baseTotal = Money::of('0');
        $netTotal = Money::of('0');
        $deltaTotal = Money::of('0');
        foreach ($lines as $line) {
            $item = $items->get($line->sale_item_id);
            $key = $line->sale_item_id.'|'.$line->disposition;
            $condition = $line->disposition === 'SELLABLE' ? 'SELLABLE' : 'HOLD';
            if (! $item || isset($seen[$key]) || $line->sale_id !== $sale->id || $line->site_id !== $return->site_id || $line->lot_id !== $item->lot_id
                || $line->product_id !== $item->product_id || ! in_array($line->disposition, ['SELLABLE', 'HOLD', 'DESTROY'], true)
                || $line->condition !== $condition
                || ! StockLocation::query()->whereKey($line->location_id)->where('type', 'SITE')->where('site_id', $return->site_id)->exists()
                || ! Lot::query()->whereKey($line->lot_id)->where('product_id', $line->product_id)->exists()) {
                throw $this->mismatch();
            }
            $seen[$key] = true;
            $qty = Quantity::of($line->qty);
            $before = Quantity::of($returned[$item->id] ?? '0');
            $after = $before->plus($qty);
            if (! $qty->isPositive() || $before->toString() !== $line->original_returned_qty_before
                || $after->toString() !== $line->original_returned_qty_after || $after->compareTo(Quantity::of($item->qty)) > 0
                || Quantity::of($line->basis_consumed_after)->minus(Quantity::of($line->basis_consumed_before))->toString() !== $qty->toString()) {
                throw $this->mismatch();
            }
            if ($line->disposition === 'DESTROY') {
                $this->access->authorize($actor, 'wastage.create', $return->site_id);
                if (! $line->wasteReason()->where('type', 'WASTE')->where('is_active', true)->exists()) {
                    throw $this->mismatch();
                }
            } elseif ($line->waste_reason_id !== null) {
                throw $this->mismatch();
            }
            $base = Money::of($line->allocated_return_amount);
            $net = Money::of($line->effective_return_amount);
            if ($base->isNegative() || $net->isNegative() || $base->minus($net)->toString() !== $line->linked_revenue_delta) {
                throw $this->mismatch();
            }
            $returned[$item->id] = $after->toString();
            $qtyTotal = $qtyTotal->plus($qty);
            $baseTotal = $baseTotal->plus($base);
            $netTotal = $netTotal->plus($net);
            $deltaTotal = $deltaTotal->plus(Money::of($line->linked_revenue_delta));
        }
        if ($lines->isEmpty() || $qtyTotal->toString() !== $return->total_qty || $baseTotal->toString() !== $return->total_original_amount
            || $netTotal->toString() !== $return->total_effective_amount || $deltaTotal->toString() !== $return->price_reversal_delta) {
            throw $this->mismatch();
        }
        // Rebuild the persisted fragment projection from committed history. The
        // current POSTING return is excluded, so neither arbitrary basis IDs nor
        // matching but fabricated header/line amounts can authorize a receipt.
        $state = $this->history->read($sale, true);
        if (! hash_equals($state['source_fingerprint'], $return->source_fingerprint)) {
            throw $this->mismatch();
        }
        $allocation = $this->amounts->allocate($state['items'], array_values($lines->map(fn (SaleReturnLine $line): array => [
            'sale_item_id' => $line->sale_item_id, 'qty' => $line->qty, 'disposition' => $line->disposition,
        ])->all()));
        foreach ($lines->values() as $index => $line) {
            $allocated = $allocation['items'][$index] ?? null;
            if ($allocated === null) {
                throw $this->mismatch();
            }
            foreach (['line_no', 'sale_item_id', 'lot_id', 'product_id', 'qty', 'disposition', 'condition', 'price_basis_id',
                'original_returned_qty_before', 'original_returned_qty_after', 'basis_consumed_before', 'basis_consumed_after',
                'allocated_return_amount', 'effective_return_amount', 'linked_revenue_delta'] as $field) {
                if ($line->getAttribute($field) !== $allocated[$field]) {
                    throw $this->mismatch();
                }
            }
        }

        return [$return, $lines];
    }

    /** @param Collection<int, SaleReturnLine> $sourceLines
     * @return array<string, string>
     */
    public function expected(SaleReturn $return, Collection $sourceLines): array
    {
        $expected = [];
        foreach ($sourceLines as $line) {
            $key = $this->key($return->site_id, $line->location_id, $line->lot_id, $line->condition);
            $expected[$key] = Quantity::of($expected[$key] ?? '0')->plus(Quantity::of($line->qty))->toString();
        }

        return $expected;
    }

    /** @param array<string, string> $expected
     * @param  list<array<string, mixed>>  $lines
     */
    public function assertMovements(SaleReturn $return, array $expected, array $lines): void
    {
        $actual = [];
        foreach ($lines as $line) {
            $key = $this->key($line['site_id'], $line['location_id'], $line['lot_id'], $line['condition']);
            if ($line['site_id'] !== $return->site_id || $line['shift_id'] !== $return->shift_id
                || $line['business_period_id'] !== $return->business_period_id || isset($actual[$key])) {
                throw $this->mismatch();
            }
            $actual[$key] = Quantity::of($line['qty_delta'])->toString();
        }
        ksort($expected);
        ksort($actual);
        if ($expected === [] || $expected !== $actual) {
            throw $this->mismatch();
        }
    }

    public function key(string $site, string $location, string $lot, string $condition): string
    {
        return $site.'|'.$location.'|'.$lot.'|'.$condition;
    }

    public function mismatch(): DomainError
    {
        return new DomainError('STOCK_SOURCE_LINES_MISMATCH', 'Sổ trả phải khớp đầy đủ dòng bán gốc, tình trạng, số lượng và tổng phiếu.');
    }
}
