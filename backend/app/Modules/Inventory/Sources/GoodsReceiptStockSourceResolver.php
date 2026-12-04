<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Sources;

use App\Models\GoodsReceipt;
use App\Models\Lot;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Support\Decimal\Quantity;
use App\Support\Errors\DomainError;

final class GoodsReceiptStockSourceResolver implements StockSourceResolver
{
    public function __construct(private Access $access) {}

    public function siteIds(string $documentId): array
    {
        return [GoodsReceipt::query()->whereKey($documentId)->firstOrFail()->site_id];
    }

    public function authorize(User $actor, string $type, string $documentId, array $lines): void
    {
        $receipt = GoodsReceipt::query()->whereKey($documentId)->lockForUpdate()->firstOrFail();
        $this->access->authorize($actor, 'goods-receipts.create', $receipt->site_id);
        if ($type !== 'SUPPLIER_RECEIPT' || $receipt->status !== 'POSTED' || $receipt->received_by !== $actor->id) {
            throw new DomainError('STOCK_SOURCE_NOT_POSTED', 'Nguồn nhận hàng chưa được ghi nhận bởi người xác nhận.');
        }
        if ($receipt->shift_id === null && $receipt->receipt_channel !== 'OFFICE') {
            throw new DomainError('STOCK_SOURCE_SCOPE_MISMATCH', 'Phiếu nhận tại sạp bắt buộc gắn với ca đang mở.');
        }
        $sourceLines = $receipt->lines()->orderBy('id')->lockForUpdate()->get();
        $lots = Lot::query()->whereIn('origin_receipt_line_id', $sourceLines->pluck('id'))->orderBy('id')->lockForUpdate()->get()->keyBy('origin_receipt_line_id');
        $expected = [];
        $total = Quantity::of('0');
        foreach ($sourceLines as $source) {
            $lot = $lots->get($source->id);
            if (! $lot || $lot->origin_type !== 'SUPPLIER_RECEIPT' || $lot->product_id !== $source->product_id
                || $lot->original_qty !== $source->accepted_qty || ! $lot->origin_received_at?->equalTo($receipt->received_at)
                || ! $lot->fifo_at->equalTo($receipt->received_at)) {
                throw new DomainError('STOCK_SOURCE_LINES_MISMATCH', 'Lô phải khớp dòng thực nhận, số kg và thời điểm nhận gốc.');
            }
            $expected[$lot->id.'|'.$source->condition] = $source->accepted_qty;
            $total = $total->plus(Quantity::of($source->accepted_qty));
        }
        $actual = [];
        foreach ($lines as $line) {
            if ($line['site_id'] !== $receipt->site_id || $line['shift_id'] !== $receipt->shift_id || $line['business_period_id'] !== $receipt->business_period_id) {
                throw new DomainError('STOCK_SOURCE_SCOPE_MISMATCH', 'Phát sinh kho phải thuộc đúng điểm, ca và kỳ của phiếu nhận.');
            }
            $key = $line['lot_id'].'|'.$line['condition'];
            if (isset($actual[$key])) {
                throw new DomainError('STOCK_SOURCE_LINES_MISMATCH', 'Dòng nhận hàng bị lặp.');
            }
            $actual[$key] = $line['qty_delta'];
        }
        ksort($expected);
        ksort($actual);
        if ($expected === [] || $expected !== $actual || $total->toString() !== $receipt->total_qty) {
            throw new DomainError('STOCK_SOURCE_LINES_MISMATCH', 'Sổ kho phải khớp đầy đủ các dòng và tổng lượng phiếu nhận.');
        }
    }
}
