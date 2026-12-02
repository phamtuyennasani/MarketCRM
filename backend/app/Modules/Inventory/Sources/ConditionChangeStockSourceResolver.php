<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Sources;

use App\Models\StockBalance;
use App\Models\StockConditionChange;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Support\Decimal\Quantity;
use App\Support\Errors\DomainError;

final class ConditionChangeStockSourceResolver implements StockSourceResolver
{
    public function __construct(private Access $access) {}

    public function siteIds(string $documentId): array
    {
        return [StockConditionChange::query()->whereKey($documentId)->firstOrFail()->site_id];
    }

    public function authorize(User $actor, string $type, string $documentId, array $lines): void
    {
        $document = StockConditionChange::query()->whereKey($documentId)->lockForUpdate()->firstOrFail();
        $this->access->authorize($actor, $document->from_condition === 'SELLABLE' ? 'hold.create' : 'hold.release', $document->site_id);
        if ($type !== 'CONDITION_CHANGE' || $document->status !== 'POSTED' || $document->posted_by !== $actor->id) {
            throw new DomainError('STOCK_SOURCE_NOT_POSTED', 'Nguồn chuyển tình trạng phải do người ghi sổ xác nhận.');
        }
        $expected = [];
        $total = Quantity::of('0');
        foreach ($document->lines()->orderBy('id')->lockForUpdate()->get() as $line) {
            foreach ([$document->from_condition, $document->to_condition] as $condition) {
                $before = $condition === $document->from_condition ? $line->from_before_qty : $line->to_before_qty;
                $balance = StockBalance::query()->where('location_id', $line->location_id)->where('lot_id', $line->lot_id)->where('condition', $condition)->first();
                if (($balance->qty ?? '0.000') !== $before) {
                    throw $this->mismatch();
                }
                $qty = Quantity::of($line->qty);
                $expected[$this->key($document->site_id, $line->location_id, $line->lot_id, $condition)] = ($condition === $document->from_condition ? $qty->negated() : $qty)->toString();
            }
            $total = $total->plus(Quantity::of($line->qty));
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
        return new DomainError('STOCK_SOURCE_LINES_MISMATCH', 'Chuyển tình trạng phải ghi đủ cặp giảm/tăng đúng nguồn và số dư.');
    }
}
