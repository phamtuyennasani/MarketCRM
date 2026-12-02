<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Sources;

use App\Models\Sale;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Support\Decimal\Money;
use App\Support\Decimal\Quantity;
use App\Support\Errors\DomainError;

final class SaleStockSourceResolver implements StockSourceResolver
{
    public function __construct(private Access $access) {}

    public function siteIds(string $documentId): array
    {
        return [Sale::query()->whereKey($documentId)->firstOrFail()->site_id];
    }

    public function authorize(User $actor, string $type, string $documentId, array $lines): void
    {
        $sale = Sale::query()->whereKey($documentId)->lockForUpdate()->firstOrFail();
        $this->access->authorize($actor, 'sales.create', $sale->site_id);
        if ($type !== 'SALE' || $sale->status !== 'POSTED' || $sale->seller_id !== $actor->id) {
            throw new DomainError('STOCK_SOURCE_NOT_POSTED', 'Nguồn bán chưa được ghi nhận bởi người xác nhận.');
        }
        $groups = $sale->groups()->orderBy('id')->lockForUpdate()->get();
        $items = $sale->items()->orderBy('id')->lockForUpdate()->get()->groupBy('sale_group_id');
        $expected = [];
        $totalQty = Quantity::of('0');
        $totalAmount = Money::of('0');
        foreach ($groups as $group) {
            $groupQty = Quantity::of('0');
            $groupAmount = Money::of('0');
            foreach ($items->get($group->id, collect()) as $item) {
                if ($item->product_id !== $group->product_id || $item->unit_price !== $group->unit_price) {
                    throw $this->mismatch();
                }
                $qty = Quantity::of($item->qty);
                $groupQty = $groupQty->plus($qty);
                $groupAmount = $groupAmount->plus(Money::of($item->line_amount));
                $key = $item->lot_id.'|SELLABLE';
                $expected[$key] = Quantity::of($expected[$key] ?? '0')->minus($qty)->toString();
            }
            if ($groupQty->toString() !== $group->total_qty || $groupAmount->toString() !== $group->confirmed_amount) {
                throw $this->mismatch();
            }
            $totalQty = $totalQty->plus($groupQty);
            $totalAmount = $totalAmount->plus($groupAmount);
        }
        $actual = [];
        foreach ($lines as $line) {
            if ($line['site_id'] !== $sale->site_id || $line['shift_id'] !== $sale->shift_id || $line['business_period_id'] !== $sale->business_period_id) {
                throw new DomainError('STOCK_SOURCE_SCOPE_MISMATCH', 'Xuất bán phải thuộc đúng điểm, ca và kỳ của đơn.');
            }
            $qty = Quantity::of($line['qty_delta']);
            if ($line['condition'] !== 'SELLABLE' || ! $qty->isNegative()) {
                throw $this->mismatch();
            }
            $key = $line['lot_id'].'|'.$line['condition'];
            $actual[$key] = Quantity::of($actual[$key] ?? '0')->plus($qty)->toString();
        }
        ksort($expected);
        ksort($actual);
        if ($expected === [] || $expected !== $actual || $totalQty->toString() !== $sale->total_qty || $totalAmount->toString() !== $sale->total_amount) {
            throw $this->mismatch();
        }
    }

    private function mismatch(): DomainError
    {
        return new DomainError('STOCK_SOURCE_LINES_MISMATCH', 'Sổ kho phải khớp đầy đủ dòng lô, nhóm và tổng lượng/tiền của đơn bán.');
    }
}
