<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Sources;

use App\Models\StockBalance;
use App\Models\User;
use App\Models\WasteDocument;
use App\Modules\Identity\Access;
use App\Support\Decimal\Quantity;
use App\Support\Errors\DomainError;

final class WasteDocumentStockSourceResolver implements StockSourceResolver
{
    public function __construct(private Access $access) {}

    public function siteIds(string $documentId): array
    {
        return [WasteDocument::query()->whereKey($documentId)->firstOrFail()->site_id];
    }

    public function authorize(User $actor, string $type, string $documentId, array $lines): void
    {
        $document = WasteDocument::query()->whereKey($documentId)->lockForUpdate()->firstOrFail();
        $this->access->authorize($actor, 'wastage.create', $document->site_id);
        if ($type !== 'WASTE' || $document->status !== 'POSTED' || $document->posted_by !== $actor->id || $document->stock_count_id !== null || $document->sale_return_id !== null) {
            throw new DomainError('STOCK_SOURCE_NOT_POSTED', 'Nguồn hao hụt thường phải do người ghi sổ xác nhận trong ca mở.');
        }
        $expected = [];
        $total = Quantity::of('0');
        foreach ($document->lines()->orderBy('id')->lockForUpdate()->get() as $line) {
            if ($line->sale_return_line_id !== null || $line->stock_count_line_id !== null) {
                throw $this->mismatch();
            }
            $qty = Quantity::of($line->qty);
            $balance = StockBalance::query()->where('location_id', $line->location_id)->where('lot_id', $line->lot_id)->where('condition', $line->condition)->first();
            if (($balance->qty ?? '0.000') !== $line->before_qty || ! $line->reason()->where('type', 'WASTE')->where('is_active', true)->exists()) {
                throw $this->mismatch();
            }
            $expected[$this->key($document->site_id, $line->location_id, $line->lot_id, $line->condition)] = $qty->negated()->toString();
            $total = $total->plus($qty);
        }
        $actual = [];
        foreach ($lines as $line) {
            if ($line['shift_id'] !== $document->shift_id || $line['business_period_id'] !== $document->business_period_id) {
                throw $this->mismatch();
            }
            $key = $this->key($line['site_id'], $line['location_id'], $line['lot_id'], $line['condition']);
            if (isset($actual[$key])) {
                throw $this->mismatch();
            }
            $actual[$key] = Quantity::of($line['qty_delta'])->toString();
        }
        ksort($expected);
        ksort($actual);
        if ($expected === [] || $expected !== $actual || $total->toString() !== $document->total_qty) {
            throw $this->mismatch();
        }
    }

    private function key(string $site, string $location, string $lot, string $condition): string
    {
        return $site.'|'.$location.'|'.$lot.'|'.$condition;
    }

    private function mismatch(): DomainError
    {
        return new DomainError('STOCK_SOURCE_LINES_MISMATCH', 'Sổ hao hụt phải khớp đầy đủ nguồn, số dư và lượng đã xác nhận.');
    }
}
