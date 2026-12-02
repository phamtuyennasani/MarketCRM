<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Services;

use App\Models\Lot;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\StockBalance;
use App\Models\StockCount;
use App\Models\StockCountLine;
use App\Models\StockEvent;
use App\Models\StockLocation;
use App\Models\StockMovement;
use App\Modules\Sales\Services\SaleRevenueSnapshot;
use App\Support\Commands\CanonicalPayload;
use App\Support\Decimal\Money;
use App\Support\Decimal\Quantity;
use App\Support\Errors\DomainError;
use Illuminate\Database\Eloquent\Collection;

final class StockCountBook
{
    public function __construct(private CanonicalPayload $payloads, private SaleRevenueSnapshot $revenue, private StockCountObservations $observations) {}

    /**
     * Called only while the owning command holds site and shift locks.
     * Membership is frozen by actual IDs, not a UUID or wall-clock high-water mark.
     *
     * @return array{lines: list<array<string, mixed>>, source_manifest: list<array<string, mixed>>, cutoff_totals: array<string, mixed>, cutoff_total_qty: string, cutoff_sales_qty: string, cutoff_sales_amount: string, cutoff_fingerprint: string}
     */
    public function capture(Shift $shift): array
    {
        $location = StockLocation::query()->where('site_id', $shift->site_id)->where('type', 'SITE')->lockForUpdate()->firstOrFail();
        $balanceLotIds = StockBalance::query()->where('location_id', $location->id)->where('qty', '>', '0')->pluck('lot_id')->all();
        $activityLotIds = StockMovement::query()->where('location_type', 'SITE')->where('site_id', $shift->site_id)->where('shift_id', $shift->id)->pluck('lot_id')->all();
        $observations = $this->observations->capture($shift->site_id);
        $lotIds = array_values(array_unique([...$balanceLotIds, ...$activityLotIds, ...array_column($observations, 'lot_id')]));
        sort($lotIds, SORT_STRING);
        $lots = Lot::query()->with('product')->whereIn('id', $lotIds)->orderBy('id')->lockForUpdate()->get();
        $balances = StockBalance::query()->where('location_id', $location->id)->orderBy('lot_id')->orderBy('condition')->lockForUpdate()->get()
            ->keyBy(fn (StockBalance $balance): string => $balance->lot_id.'|'.$balance->condition);
        $lines = [];
        $bookRows = [];
        $total = Quantity::of('0');
        foreach ($lots as $lot) {
            foreach (['SELLABLE', 'HOLD'] as $condition) {
                $balance = $balances->get($lot->id.'|'.$condition);
                $qty = $balance->qty ?? '0.000';
                $row = ['line_no' => count($lines) + 1, 'site_id' => $shift->site_id, 'location_id' => $location->id,
                    'lot_id' => $lot->id, 'product_id' => $lot->product_id, 'condition' => $condition,
                    'book_qty' => $qty, 'book_balance_id' => $balance?->id, 'book_balance_version' => $balance?->version];
                $lines[] = $row;
                $bookRows[] = [...$row, 'lot_code' => $lot->lot_code, 'product_code' => $lot->product->code, 'product_name' => $lot->product->name];
                $total = $total->plus(Quantity::of($qty));
            }
        }
        $eventIds = StockMovement::query()->where('location_type', 'SITE')->where('site_id', $shift->site_id)->distinct()->pluck('event_id')->all();
        $manifest = [];
        foreach (StockEvent::query()->whereIn('id', $eventIds)->orderBy('posted_at')->orderBy('id')->get() as $event) {
            $manifest[] = ['event_id' => $event->id, 'type' => $event->type, 'source_type' => $event->source_document_type,
                'source_id' => $event->source_document_id, 'posted_at' => $event->posted_at->utc()->format('Y-m-d\TH:i:s.u\Z')];
        }
        $transitEventIds = StockMovement::query()->where('location_type', 'TRANSIT')->where('site_id', $shift->site_id)
            ->where('shift_id', $shift->id)->distinct()->pluck('event_id')->all();
        $transitManifest = [];
        foreach (StockEvent::query()->whereIn('id', $transitEventIds)->orderBy('posted_at')->orderBy('id')->get() as $event) {
            $transitManifest[] = ['event_id' => $event->id, 'type' => $event->type, 'source_type' => $event->source_document_type,
                'source_id' => $event->source_document_id, 'posted_at' => $event->posted_at->utc()->format('Y-m-d\TH:i:s.u\Z')];
        }
        $movements = [];
        $transitMovements = [];
        foreach (StockMovement::query()->where('site_id', $shift->site_id)->where('shift_id', $shift->id)->orderBy('event_id')->orderBy('line_no')->get() as $movement) {
            if ($movement->location_type === 'TRANSIT') {
                $transitMovements[$movement->event_type] = Quantity::of($transitMovements[$movement->event_type] ?? '0')->plus(Quantity::of($movement->qty_delta))->toString();

                continue;
            }
            $movements[$movement->event_type] = Quantity::of($movements[$movement->event_type] ?? '0')->plus(Quantity::of($movement->qty_delta))->toString();
        }
        ksort($movements);
        ksort($transitMovements);
        $salesQty = Quantity::of('0');
        $salesAmount = Money::of('0');
        $salesCount = 0;
        foreach (Sale::query()->where('site_id', $shift->site_id)->where('shift_id', $shift->id)->orderBy('id')->get() as $sale) {
            $salesQty = $salesQty->plus(Quantity::of($sale->total_qty));
            $salesAmount = $salesAmount->plus(Money::of($sale->total_amount));
            $salesCount++;
        }
        $revenue = $this->revenue->capture($shift);
        $totals = ['movements' => $movements, 'transit_responsibility_movements' => $transitMovements,
            'transit_source_manifest' => $transitManifest,
            'transfer_observations' => $observations, 'sales_count' => $salesCount, ...$revenue,
            'recorded_waste_qty' => Quantity::of($movements['WASTE'] ?? '0')->negated()->toString(), 'book_rows' => $bookRows];
        $frozen = ['lines' => $lines, 'source_manifest' => $manifest, 'cutoff_totals' => $totals,
            'cutoff_total_qty' => $total->toString(), 'cutoff_sales_qty' => $salesQty->toString(), 'cutoff_sales_amount' => $salesAmount->toString()];

        return [...$frozen, 'cutoff_fingerprint' => $this->payloads->hash($frozen)];
    }

    /** @param Collection<int, StockCountLine> $lines */
    public function fingerprint(StockCount $count, Collection $lines): string
    {
        $rows = [];
        foreach ($lines->sortBy('line_no') as $line) {
            $rows[] = ['id' => $line->id, 'line_no' => $line->line_no, 'lot_id' => $line->lot_id, 'condition' => $line->condition,
                'book_qty' => $line->book_qty, 'book_balance_id' => $line->book_balance_id, 'book_balance_version' => $line->book_balance_version,
                'actual_qty' => $line->actual_qty, 'new_waste_qty' => $line->new_waste_qty, 'waste_reason_id' => $line->waste_reason_id,
                'adjustment_reason_id' => $line->adjustment_reason_id, 'verification_note' => $line->verification_note, 'notes' => $line->notes];
        }

        $payload = ['cutoff_fingerprint' => $count->cutoff_fingerprint, 'lines' => $rows, 'attachment_ids' => $count->attachment_ids];
        $physical = $this->observations->rows($count);
        if ($physical !== []) {
            $payload['physical_lots'] = $physical;
        }

        return $this->payloads->hash($payload);
    }

    /**
     * Detect an unexpected writer or a changed frozen row before applying approved deltas.
     * Site lock still owns serialization. Lot locks also stabilize the visible cost version.
     *
     * @param  Collection<int, StockCountLine>  $lines
     * @return Collection<int, Lot>
     */
    public function assertCurrent(StockCount $count, Collection $lines): Collection
    {
        $this->observations->assertCurrent($count);
        $location = StockLocation::query()->where('site_id', $count->site_id)->where('type', 'SITE')->lockForUpdate()->firstOrFail();
        $lotIds = $lines->pluck('lot_id')->unique()->sort()->values()->all();
        $lots = Lot::query()->with('currentCostVersion')->whereIn('id', $lotIds)->orderBy('id')->lockForUpdate()->get();
        if ($lots->count() !== count($lotIds)) {
            throw $this->changed();
        }
        $balances = StockBalance::query()->where('location_id', $location->id)->orderBy('lot_id')->orderBy('condition')->lockForUpdate()->get()
            ->keyBy(fn (StockBalance $balance): string => $balance->lot_id.'|'.$balance->condition);
        $frozenKeys = [];
        foreach ($lines as $line) {
            $key = $line->lot_id.'|'.$line->condition;
            $frozenKeys[$key] = true;
            $balance = $balances->get($key);
            if ($line->location_id !== $location->id || $line->site_id !== $count->site_id
                || $line->book_balance_id !== $balance?->id || $line->book_balance_version !== $balance?->version
                || $line->book_qty !== ($balance->qty ?? '0.000')) {
                throw $this->changed();
            }
        }
        foreach ($balances as $key => $balance) {
            // Old exhausted lots retain zero balance rows for ledger history;
            // only a new positive balance outside this count changes its book.
            if (! isset($frozenKeys[$key]) && Quantity::of($balance->qty)->isPositive()) {
                throw $this->changed();
            }
        }

        return $lots;
    }

    private function changed(): DomainError
    {
        return new DomainError('STOCK_COUNT_BOOK_CHANGED', 'Sổ kho khác mốc đã kiểm kê. Không ghi chênh lệch trên số dư đã thay đổi.');
    }
}
