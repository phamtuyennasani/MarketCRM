<?php

namespace App\Modules\Inventory\Sources;

use App\Models\Lot;
use App\Models\OpeningBalance;
use App\Models\OpeningBalanceLine;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Support\Decimal\Quantity;
use App\Support\Errors\DomainError;
use Illuminate\Auth\Access\AuthorizationException;

final class OpeningStockSourceResolver implements StockSourceResolver
{
    public function __construct(private Access $access) {}

    public function siteIds(string $documentId): array
    {
        $source = OpeningBalance::query()->findOrFail($documentId);

        return [$source->site_id];
    }

    public function authorize(User $actor, string $type, string $documentId, array $lines): void
    {
        $source = OpeningBalance::query()->lockForUpdate()->findOrFail($documentId);
        $this->access->authorize($actor, 'opening-balances.manage', $source->site_id);
        if ($type !== 'OPENING' || $source->status !== 'POSTED' || $source->posted_by !== $actor->id || ! $source->count_confirmed
            || $source->counted_total_qty === null || Quantity::of($source->total_qty)->compareTo(Quantity::of($source->counted_total_qty)) !== 0) {
            throw new DomainError('STOCK_SOURCE_NOT_POSTED', 'Chứng từ tồn đầu chưa được xác nhận hợp lệ bởi người ghi sổ.');
        }
        $sourceLines = OpeningBalanceLine::query()->where('opening_balance_id', $source->id)->orderBy('lot_id')->orderBy('condition')->lockForUpdate()->get();
        $expected = [];
        $total = Quantity::of('0.000');
        foreach ($sourceLines as $line) {
            $expected[$line->lot_id.'|'.$line->condition] = Quantity::of($line->qty)->toString();
            $total = $total->plus(Quantity::of($line->qty));
        }
        foreach (Lot::query()->whereIn('id', $sourceLines->pluck('lot_id'))->get() as $lot) {
            $origin = OpeningBalance::query()->whereKey($lot->opening_balance_id)->first();
            if ($lot->origin_type !== 'OPENING' || ! $origin || $origin->status !== 'POSTED') {
                throw new DomainError('STOCK_SOURCE_LINES_MISMATCH', 'Lô tồn đầu phải có chứng từ gốc đã ghi sổ.');
            }
            if ($origin->id !== $source->id && ! $this->access->allows($actor, 'stock.view', $origin->site_id)
                && ! $this->access->allows($actor, 'opening-balances.manage', $origin->site_id)) {
                throw new AuthorizationException('Bạn không có quyền xem chứng từ gốc của lô tồn đầu dùng chung.');
            }
        }
        $actual = [];
        foreach ($lines as $line) {
            if ($line['site_id'] !== $source->site_id || $line['shift_id'] !== null || $line['business_period_id'] !== null) {
                throw new DomainError('STOCK_SOURCE_SCOPE_MISMATCH', 'Phát sinh kho không thuộc điểm hoặc phạm vi của chứng từ tồn đầu.');
            }
            $key = $line['lot_id'].'|'.$line['condition'];
            if (isset($actual[$key])) {
                throw new DomainError('STOCK_SOURCE_LINES_MISMATCH', 'Dòng tồn đầu bị lặp.');
            }
            $actual[$key] = $line['qty_delta'];
        }
        ksort($expected);
        ksort($actual);
        if ($actual !== $expected || $total->compareTo(Quantity::of($source->total_qty)) !== 0) {
            throw new DomainError('STOCK_SOURCE_LINES_MISMATCH', 'Phát sinh kho phải khớp đầy đủ dòng và tổng lượng trên chứng từ tồn đầu.');
        }
    }
}
