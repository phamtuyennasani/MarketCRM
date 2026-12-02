<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Services;

use App\Models\InventoryAdjustment;
use App\Models\InventoryAdjustmentLine;
use App\Models\Lot;
use App\Models\Shift;
use App\Models\ShiftCloseCostLot;
use App\Models\ShiftCloseSnapshot;
use App\Models\StockCount;
use App\Models\StockCountLine;
use App\Models\User;
use App\Models\WasteDocument;
use App\Models\WasteDocumentLine;
use App\Modules\Inventory\Actions\PostStockEvent;
use App\Support\Clock\Clock;
use App\Support\Commands\CanonicalPayload;
use App\Support\Commands\CommandContext;
use App\Support\Decimal\Quantity;
use App\Support\Errors\DomainError;
use Illuminate\Database\Eloquent\Collection;

final class CloseStockCount
{
    public function __construct(private PostStockEvent $stock, private StockCountBook $book, private CanonicalPayload $payloads, private Clock $clock, private StockCountObservations $observations) {}

    /**
     * The outer CloseShift command owns the transaction and COUNTING/POSTING guards.
     *
     * @param  Collection<int, StockCountLine>  $lines
     */
    public function post(User $actor, Shift $shift, StockCount $count, Collection $lines, CommandContext $context): ShiftCloseSnapshot
    {
        $lots = $this->book->assertCurrent($count, $lines);
        $now = $this->clock->now();
        $wasteRows = [];
        $adjustmentRows = [];
        $actualRows = [];
        $bookRows = $count->cutoff_totals['book_rows'] ?? null;
        if (! is_array($bookRows) || ! array_is_list($bookRows)) {
            throw new DomainError('STOCK_COUNT_CUTOFF_INVALID', 'Thiếu ảnh chụp sổ của phiên kiểm kê.');
        }
        $labels = array_column($bookRows, null, 'line_no');
        $actualTotal = Quantity::of('0');
        $wasteTotal = Quantity::of('0');
        $adjustmentTotal = Quantity::of('0');
        foreach ($lines->sortBy('line_no') as $line) {
            $label = $labels[$line->line_no] ?? null;
            if (! is_array($label) || ($label['lot_id'] ?? null) !== $line->lot_id || ($label['condition'] ?? null) !== $line->condition) {
                throw new DomainError('STOCK_COUNT_CUTOFF_INVALID', 'Dòng kiểm kê không khớp ảnh chụp sổ gốc.');
            }
            $waste = Quantity::of($line->new_waste_qty);
            $delta = Quantity::of($line->adjustment_qty);
            $scope = ['site_id' => $count->site_id, 'location_id' => $line->location_id, 'lot_id' => $line->lot_id,
                'product_id' => $line->product_id, 'condition' => $line->condition, 'stock_count_line_id' => $line->id, 'notes' => $line->notes];
            if ($waste->isPositive()) {
                $wasteRows[] = [...$scope, 'line_no' => count($wasteRows) + 1, 'qty' => $waste->toString(),
                    'before_qty' => $line->book_qty, 'after_qty' => $line->expected_qty, 'reason_id' => $line->waste_reason_id];
            }
            if (! $delta->isZero()) {
                $adjustmentRows[] = [...$scope, 'line_no' => count($adjustmentRows) + 1, 'qty_delta' => $delta->toString(),
                    'before_qty' => $line->expected_qty, 'after_qty' => $line->actual_qty,
                    'reason_id' => $line->adjustment_reason_id, 'verification_note' => $line->verification_note];
            }
            $actualRows[] = ['stock_count_line_id' => $line->id, 'line_no' => $line->line_no, 'lot_id' => $line->lot_id,
                'lot_code' => $label['lot_code'], 'product_code' => $label['product_code'], 'product_name' => $label['product_name'],
                'product_id' => $line->product_id, 'condition' => $line->condition, 'book_qty' => $line->book_qty,
                'actual_qty' => $line->actual_qty, 'new_waste_qty' => $line->new_waste_qty, 'expected_qty' => $line->expected_qty,
                'adjustment_qty' => $line->adjustment_qty, 'waste_reason_id' => $line->waste_reason_id,
                'adjustment_reason_id' => $line->adjustment_reason_id, 'verification_note' => $line->verification_note, 'notes' => $line->notes];
            $actualTotal = $actualTotal->plus(Quantity::of($line->actual_qty));
            $wasteTotal = $wasteTotal->plus($waste);
            $adjustmentTotal = $adjustmentTotal->plus($delta);
        }
        $scope = ['site_id' => $count->site_id, 'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id,
            'stock_count_id' => $count->id, 'stock_count_version' => $count->approved_version, 'status' => 'POSTED', 'version' => 1,
            'created_by' => $actor->id, 'posted_by' => $actor->id, 'posted_at' => $now, 'notes' => 'Ghi khi chốt kiểm kê '.$count->code];
        $eventIds = [];
        $stockKey = hash('sha256', $context->operation.'|'.$context->requestKey.'|'.$count->id);
        if ($wasteRows !== []) {
            $document = WasteDocument::query()->create([...$scope, 'code' => $count->code.'-HH', 'total_qty' => $wasteTotal->toString(), 'attachment_ids' => []]);
            foreach ($wasteRows as $row) {
                WasteDocumentLine::query()->create([...$row, 'waste_document_id' => $document->id]);
            }
            $event = $this->stock->post($actor, 'WASTE', 'STOCK_COUNT_WASTE', $document->id, $stockKey,
                $this->movements($wasteRows, $shift, true));
            $eventIds[] = $event->id;
        }
        if ($adjustmentRows !== []) {
            $document = InventoryAdjustment::query()->create([...$scope, 'code' => $count->code.'-DC', 'total_qty_delta' => $adjustmentTotal->toString()]);
            foreach ($adjustmentRows as $row) {
                InventoryAdjustmentLine::query()->create([...$row, 'inventory_adjustment_id' => $document->id]);
            }
            $event = $this->stock->post($actor, 'COUNT_ADJUSTMENT', 'STOCK_COUNT_ADJUSTMENT', $document->id, $stockKey,
                $this->movements($adjustmentRows, $shift, false));
            $eventIds[] = $event->id;
        }
        $frozen = ['site_id' => $count->site_id, 'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id,
            'stock_count_id' => $count->id, 'stock_count_version' => $count->approved_version, 'closed_by' => $actor->id,
            'cutoff_at' => $count->cutoff_at, 'cutoff_total_qty' => $count->cutoff_total_qty,
            'cutoff_sales_qty' => $count->cutoff_sales_qty, 'cutoff_sales_amount' => $count->cutoff_sales_amount,
            'actual_total_qty' => $actualTotal->toString(), 'new_waste_total_qty' => $wasteTotal->toString(), 'adjustment_total_qty' => $adjustmentTotal->toString(),
            'book_rows' => $bookRows, 'actual_rows' => $actualRows, 'cutoff_totals' => $count->cutoff_totals,
            'physical_lots' => $this->observations->rows($count),
            'source_manifest' => $count->source_manifest, 'close_event_ids' => $eventIds, 'version' => 1];
        // Hash JSON data only; dates have an explicit wire representation.
        $fingerprint = $this->payloads->hash([...$frozen, 'cutoff_at' => $count->cutoff_at->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'closed_at' => $now->format('Y-m-d\TH:i:s.u\Z'), 'cost_snapshot_at' => $now->format('Y-m-d\TH:i:s.u\Z'),
            'cost_lots' => $this->costRows($lots)]);
        $snapshot = ShiftCloseSnapshot::query()->create([...$frozen, 'closed_at' => $now, 'cost_snapshot_at' => $now, 'snapshot_fingerprint' => $fingerprint]);
        foreach ($this->costRows($lots) as $cost) {
            ShiftCloseCostLot::query()->create([...$cost, 'shift_close_snapshot_id' => $snapshot->id]);
        }

        return $snapshot;
    }

    /** @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private function movements(array $rows, Shift $shift, bool $waste): array
    {
        return array_map(fn (array $row): array => ['site_id' => $shift->site_id, 'location_id' => $row['location_id'],
            'lot_id' => $row['lot_id'], 'condition' => $row['condition'],
            'qty_delta' => $waste ? Quantity::of($row['qty'])->negated()->toString() : $row['qty_delta'],
            'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id], $rows);
    }

    /** @param Collection<int, Lot> $lots
     * @return list<array<string, mixed>>
     */
    private function costRows(Collection $lots): array
    {
        $rows = [];
        foreach ($lots as $lot) {
            $rows[] = ['lot_id' => $lot->id, 'cost_status' => $lot->cost_status,
                'cost_version_id' => $lot->current_cost_version_id, 'cost_version_number' => $lot->currentCostVersion?->version,
                'cost_recorded_at' => $lot->currentCostVersion?->recorded_at?->utc()->format('Y-m-d\TH:i:s.u\Z')];
        }

        return $rows;
    }
}
