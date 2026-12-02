<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Sources;

use App\Models\InventoryAdjustment;
use App\Models\Shift;
use App\Models\StockCount;
use App\Models\User;
use App\Models\WasteDocument;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Services\StockCountBook;
use App\Support\Decimal\Quantity;
use App\Support\Errors\DomainError;

final class CountPostingSourceProof
{
    public function __construct(private Access $access, private StockCountBook $book) {}

    /** @param list<array<string, mixed>> $lines */
    public function authorize(User $actor, string $type, WasteDocument|InventoryAdjustment $document, array $lines, bool $waste): void
    {
        $this->access->authorize($actor, 'shifts.close', $document->site_id);
        $count = StockCount::query()->whereKey($document->stock_count_id)->lockForUpdate()->first();
        $shift = Shift::query()->whereKey($document->shift_id)->lockForUpdate()->first();
        if ($type !== ($waste ? 'WASTE' : 'COUNT_ADJUSTMENT') || $document->status !== 'POSTED' || $document->posted_by !== $actor->id
            || ! $count || $count->status !== 'POSTING' || $count->posting_by !== $actor->id || $count->approved_version !== $count->version
            || $document->stock_count_version !== $count->approved_version || ! $shift || $shift->status !== 'COUNTING'
            || $count->site_id !== $document->site_id || $count->shift_id !== $document->shift_id || $count->business_period_id !== $document->business_period_id
            || $shift->site_id !== $document->site_id || $shift->business_period_id !== $document->business_period_id) {
            throw new DomainError('STOCK_COUNT_SOURCE_NOT_POSTING', 'Chỉ lệnh chốt ca được ghi các khoản của phiên kiểm kê đã duyệt.');
        }
        $countLines = $count->lines()->orderBy('line_no')->lockForUpdate()->get();
        if (! hash_equals($count->approved_fingerprint ?? '', $this->book->fingerprint($count, $countLines))) {
            throw $this->mismatch();
        }
        $expectedCountLines = $countLines->filter(fn ($line): bool => $waste ? Quantity::of($line->new_waste_qty)->isPositive()
            : $line->adjustment_qty !== null && ! Quantity::of($line->adjustment_qty)->isZero())->keyBy('id');
        $sourceLines = $document->lines()->orderBy('line_no')->lockForUpdate()->get();
        if ($expectedCountLines->isEmpty() || $sourceLines->count() !== $expectedCountLines->count()) {
            throw $this->mismatch();
        }
        $expected = [];
        $seen = [];
        $total = Quantity::of('0');
        foreach ($sourceLines as $source) {
            $original = $expectedCountLines->get($source->stock_count_line_id);
            if (! $original || isset($seen[$original->id]) || $source->site_id !== $document->site_id
                || $source->location_id !== $original->location_id || $source->lot_id !== $original->lot_id || $source->product_id !== $original->product_id
                || $source->condition !== $original->condition || $source->reason_id !== ($waste ? $original->waste_reason_id : $original->adjustment_reason_id)
                || $source->before_qty !== ($waste ? $original->book_qty : $original->expected_qty)
                || $source->after_qty !== ($waste ? $original->expected_qty : $original->actual_qty)) {
                throw $this->mismatch();
            }
            $seen[$original->id] = true;
            $qty = Quantity::of($waste ? $source->getAttribute('qty') : $source->getAttribute('qty_delta'));
            if ($qty->toString() !== ($waste ? $original->new_waste_qty : $original->adjustment_qty)
                || (! $waste && $source->getAttribute('verification_note') !== $original->verification_note)) {
                throw $this->mismatch();
            }
            $delta = $waste ? $qty->negated() : $qty;
            $key = $source->location_id.'|'.$source->lot_id.'|'.$source->condition;
            $expected[$key] = $delta->toString();
            $total = $total->plus($qty);
        }
        if ($total->toString() !== ($waste ? $document->getAttribute('total_qty') : $document->getAttribute('total_qty_delta'))) {
            throw $this->mismatch();
        }
        $actual = [];
        foreach ($lines as $line) {
            if ($line['site_id'] !== $document->site_id || $line['shift_id'] !== $document->shift_id || $line['business_period_id'] !== $document->business_period_id) {
                throw $this->mismatch();
            }
            $key = $line['location_id'].'|'.$line['lot_id'].'|'.$line['condition'];
            if (isset($actual[$key])) {
                throw $this->mismatch();
            }
            $actual[$key] = $line['qty_delta'];
        }
        ksort($expected);
        ksort($actual);
        if ($expected !== $actual) {
            throw $this->mismatch();
        }
    }

    private function mismatch(): DomainError
    {
        return new DomainError('STOCK_SOURCE_LINES_MISMATCH', 'Sổ kho phải khớp đúng các khoản hao hụt hoặc chênh lệch của phiên đã duyệt.');
    }
}
