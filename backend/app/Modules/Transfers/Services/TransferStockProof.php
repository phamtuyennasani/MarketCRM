<?php

declare(strict_types=1);

namespace App\Modules\Transfers\Services;

use App\Models\Shift;
use App\Models\Site;
use App\Models\StockLocation;
use App\Models\Transfer;
use App\Models\TransferReceipt;
use App\Models\TransferTransitWaste;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Transfers\Data\TransferData;
use App\Modules\Transfers\TransfersAccess;
use App\Support\Commands\CanonicalPayload;
use App\Support\Errors\DomainError;

final class TransferStockProof
{
    public function __construct(private TransferPreparation $preparation, private TransferLedger $ledger,
        private Access $access, private TransfersAccess $reads, private CanonicalPayload $payloads) {}

    /** @param list<array<string, mixed>> $lines */
    public function dispatch(User $actor, string $type, string $id, array $lines): void
    {
        $transfer = Transfer::query()->whereKey($id)->lockForUpdate()->firstOrFail();
        $this->reads->viewSite($actor, $transfer->source_site_id);
        $this->access->authorize($actor, 'transfers.create', $transfer->source_site_id);
        $this->access->authorize($actor, 'stock.view', $transfer->source_site_id);
        if ($type !== 'TRANSFER_DISPATCH' || $transfer->status !== 'POSTING' || $transfer->dispatched_by !== $actor->id
            || $transfer->dispatch_shift_id === null || $transfer->dispatched_version !== $transfer->version
            || ! Site::query()->whereKey($transfer->destination_site_id)->where('is_active', true)->exists()) {
            throw $this->invalid();
        }
        $shift = Shift::query()->whereKey($transfer->dispatch_shift_id)->where('site_id', $transfer->source_site_id)
            ->where('business_period_id', $transfer->dispatch_business_period_id)->where('status', 'OPEN')->whereIn('operating_mode', ['STOCK_ONLY', 'STOCK_AND_CASH'])->firstOrFail();
        $source = $this->siteLocation($transfer->source_site_id);
        $transit = $this->transit($transfer->id);
        $items = [];
        foreach ($transfer->lines()->orderBy('line_no')->lockForUpdate()->get() as $line) {
            if ($line->dispatched_qty === null || $line->dispatched_qty !== $line->planned_qty) {
                throw $this->invalid();
            }
            $items[] = ['lot_id' => $line->lot_id, 'qty' => $line->dispatched_qty];
        }
        $this->compare($this->ledger->dispatch($shift, $source->id, $transit->id, $items), $lines);
    }

    /** @param list<array<string, mixed>> $lines */
    public function receipt(User $actor, string $type, string $id, array $lines): void
    {
        $receipt = TransferReceipt::query()->whereKey($id)->firstOrFail();
        $transfer = Transfer::query()->whereKey($receipt->transfer_id)->lockForUpdate()->firstOrFail();
        $receipt = TransferReceipt::query()->whereKey($id)->lockForUpdate()->firstOrFail();
        if ($type !== 'TRANSFER_RECEIPT' || $receipt->status !== 'POSTING' || $receipt->version !== 1
            || $receipt->posted_by !== $actor->id || $receipt->created_by !== $actor->id || $receipt->site_id !== $transfer->destination_site_id) {
            throw $this->invalid();
        }
        $inputs = [];
        foreach ($receipt->lines()->orderBy('line_no')->lockForUpdate()->get() as $line) {
            $allocations = $line->allocations()->orderBy('line_no')->lockForUpdate()->get()->map(fn ($row): array => ['condition' => $row->condition, 'qty' => $row->qty])->all();
            $inputs[] = ['transfer_line_id' => $line->transfer_line_id, 'declared_qty' => $line->declared_qty, 'allocations' => $allocations,
                'observed_location' => $line->observed_location, 'reason' => $line->reason];
        }
        $data = TransferData::command(['version' => $transfer->version, 'expected_shift_id' => $receipt->shift_id,
            'receipt_ref' => $receipt->receipt_ref, 'inspection_completed' => $receipt->inspection_completed, 'notes' => $receipt->notes, 'lines' => $inputs], 'RECEIPT');
        $prepared = $this->preparation->prepare($actor, $transfer->id, 'RECEIPT', $data, lock: true);
        if ($prepared['shift']->business_period_id !== $receipt->business_period_id
            || ! hash_equals($prepared['state']['source_fingerprint'], $receipt->source_fingerprint)
            || $prepared['allocation']['totals'] !== ['total_declared_qty' => $receipt->total_declared_qty,
                'total_accepted_qty' => $receipt->total_accepted_qty, 'total_excess_qty' => $receipt->total_excess_qty]) {
            throw $this->invalid();
        }
        $sourceLines = $receipt->lines()->orderBy('line_no')->get();
        foreach ($prepared['allocation']['lines'] as $index => $line) {
            $source = $sourceLines->get($index);
            if (! $source || $source->line_no !== $index + 1 || $source->lot_id !== $line['lot_id'] || $source->product_id !== $line['product_id']
                || $source->accepted_qty !== $line['accepted_qty'] || $source->excess_qty !== $line['excess_qty']) {
                throw $this->invalid();
            }
        }
        $this->compare($this->ledger->receipt($prepared['shift'], $this->siteLocation($receipt->site_id)->id,
            $this->transit($transfer->id)->id, $prepared['allocation']['lines']), $lines);
    }

    /** @param list<array<string, mixed>> $lines */
    public function waste(User $actor, string $type, string $id, array $lines): void
    {
        $waste = TransferTransitWaste::query()->whereKey($id)->firstOrFail();
        $transfer = Transfer::query()->whereKey($waste->transfer_id)->lockForUpdate()->firstOrFail();
        $waste = TransferTransitWaste::query()->whereKey($id)->lockForUpdate()->firstOrFail();
        if ($type !== 'TRANSIT_WASTE' || $waste->status !== 'POSTING' || $waste->version !== 1 || $waste->posted_by !== $actor->id || $waste->created_by !== $actor->id) {
            throw $this->invalid();
        }
        $data = TransferData::command(['version' => $transfer->version, 'expected_shift_id' => $waste->shift_id,
            'responsibility_site_id' => $waste->responsibility_site_id, 'transfer_line_id' => $waste->transfer_line_id,
            'discrepancy_id' => $waste->discrepancy_id, 'qty' => $waste->qty, 'reason_id' => $waste->reason_id, 'notes' => $waste->notes], 'WASTE');
        $prepared = $this->preparation->prepare($actor, $transfer->id, 'WASTE', $data, lock: true);
        $line = $prepared['allocation']['lines'][0];
        if ($waste->business_period_id !== $prepared['shift']->business_period_id || $waste->lot_id !== $line['lot_id'] || $waste->product_id !== $line['product_id']
            || ! hash_equals($prepared['state']['source_fingerprint'], $waste->source_fingerprint)) {
            throw $this->invalid();
        }
        $this->compare($this->ledger->waste($prepared['shift'], $this->transit($transfer->id)->id, $waste->lot_id, $waste->qty), $lines);
    }

    private function siteLocation(string $siteId): StockLocation
    {
        return StockLocation::query()->where('type', 'SITE')->where('site_id', $siteId)->firstOrFail();
    }

    private function transit(string $transferId): StockLocation
    {
        return StockLocation::query()->where('type', 'TRANSIT')->where('transfer_id', $transferId)->whereNull('site_id')->firstOrFail();
    }

    /** @param list<array<string, mixed>> $expected
     * @param  list<array<string, mixed>>  $actual
     */
    private function compare(array $expected, array $actual): void
    {
        $index = function (array $rows): array {
            $indexed = [];
            foreach ($rows as $row) {
                $key = $row['location_id'].'|'.$row['lot_id'].'|'.$row['condition'];
                if (isset($indexed[$key])) {
                    throw $this->invalid();
                }
                $indexed[$key] = $row;
            }

            return $indexed;
        };
        if ($expected === [] || ! hash_equals($this->payloads->hash($index($expected)), $this->payloads->hash($index($actual)))) {
            throw $this->invalid();
        }
    }

    private function invalid(): DomainError
    {
        return new DomainError('STOCK_SOURCE_LINES_MISMATCH', 'Phát sinh kho không khớp nguồn điều chuyển, ca và lượng tự do đã xác minh.');
    }
}
