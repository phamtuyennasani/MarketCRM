<?php

namespace Tests\Feature\Core\Reporting;

use App\Models\InventoryAdjustmentLine;
use App\Models\Shift;
use App\Models\Site;
use App\Models\StockEvent;
use App\Models\StockLocation;
use App\Models\StockMovement;
use App\Models\Transfer;
use App\Models\TransferCompensation;
use App\Models\TransferCompensationConfirmation;
use App\Models\TransferCompensationPosting;
use App\Models\TransferDiscrepancy;
use App\Models\TransferDiscrepancyLink;
use App\Models\TransferLine;
use App\Models\TransferReceipt;
use App\Models\TransferReceiptLine;
use App\Support\Clock\Clock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Persist historical rows directly: retired transfer writers must stay disabled. */
abstract class HistoricalTransferReportTestCase extends ValuationTestCase
{
    protected Site $destination;

    private Shift $destinationShift;

    private ?InventoryAdjustmentLine $correction = null;

    protected function historicalTransferFixture(bool $countCorrection = false, bool $secondTransfer = false): Transfer
    {
        $this->stock(['21']);
        $this->destination = Site::factory()->create();
        $this->actor->sites()->attach($this->destination);
        $this->destinationShift = Shift::factory()->create([
            'site_id' => $this->destination->id,
            'business_period_id' => Shift::query()->findOrFail($this->shift)->business_period_id,
        ]);
        $transfer = $this->historicalTransfer($secondTransfer ? '10.000' : '20.000');
        if ($secondTransfer) {
            $this->historicalTransfer('10.000');
        }
        if ($countCorrection) {
            // The imported source ledger has 1kg left before the original count.
            DB::table('stock_balances')->where('lot_id', $this->lots[0]->id)->update(['qty' => '1.000']);
            $count = $this->approveCount($this->saveCount($this->beginCount(), [
                $this->lots[0]->id.'|SELLABLE' => ['actual_qty' => '0'],
            ]));
            $this->closeCount($count);
            $this->correction = InventoryAdjustmentLine::query()->whereHas('document', fn ($q) => $q->where('stock_count_id', $count->id))->sole();
        }

        return $transfer;
    }

    protected function historicalCompensation(Transfer $transfer, string $qty = '1.000'): void
    {
        $line = $transfer->lines()->sole();
        $discrepancy = TransferDiscrepancy::query()->where('transfer_id', $transfer->id)->sole();
        $compensation = TransferCompensation::query()->create([
            'code' => 'HISTORY-'.Str::uuid(), 'mode' => $this->correction === null ? 'AVAILABLE_STOCK' : 'COUNT_CORRECTION',
            'transfer_id' => $transfer->id, 'transfer_line_id' => $line->id, 'discrepancy_id' => $discrepancy->id,
            'lot_id' => $line->lot_id, 'product_id' => $line->product_id, 'source_site_id' => $this->site->id,
            'destination_site_id' => $this->destination->id, 'site_id' => $this->destination->id,
            'correction_of_line_id' => $this->correction?->id, 'qty' => $qty, 'receipt_condition' => 'SELLABLE',
            'plan_version' => 1, 'version' => 1, 'status' => 'POSTED', 'wait_reasons' => [],
            'created_by' => $this->actor->id, 'reason' => 'Imported historical reconciliation',
            'applied_by' => $this->actor->id, 'applied_at' => app(Clock::class)->now(), 'posting_snapshot' => ['historical' => true],
        ]);
        $confirmations = [];
        foreach (['SOURCE' => $this->site, 'DESTINATION' => $this->destination] as $endpoint => $site) {
            $confirmations[$endpoint] = TransferCompensationConfirmation::query()->create([
                'compensation_id' => $compensation->id, 'endpoint' => $endpoint, 'site_id' => $site->id,
                'plan_version' => 1, 'sequence' => 1, 'basis_fingerprint' => str_repeat('a', 64),
                'confirmed_by' => $this->actor->id, 'confirmed_at' => app(Clock::class)->now(), 'proof_note' => 'Historical confirmation',
            ])->id;
        }
        $transit = StockLocation::query()->where('transfer_id', $transfer->id)->sole();
        $stages = $this->correction === null ? [] : ['COUNT_CORRECTION' => 'COUNT_COMPENSATION'];
        $stages += ['SUPPLEMENT_DISPATCH' => 'TRANSFER_ADDITIONAL_DISPATCH', 'SUPPLEMENT_RECEIPT' => 'TRANSFER_ADDITIONAL_RECEIPT'];
        foreach ($stages as $stage => $eventType) {
            $destination = $stage === 'SUPPLEMENT_RECEIPT';
            $site = $destination ? $this->destination : $this->site;
            $shift = $destination ? $this->destinationShift : Shift::query()->findOrFail($this->shift);
            $posting = TransferCompensationPosting::query()->create([
                'code' => 'HISTORY-'.Str::uuid(), 'compensation_id' => $compensation->id, 'transfer_id' => $transfer->id,
                'stage' => $stage, 'status' => 'POSTED', 'version' => 1,
                'source_confirmation_id' => $confirmations['SOURCE'], 'destination_confirmation_id' => $confirmations['DESTINATION'],
                'site_id' => $site->id, 'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id,
                'qty' => $qty, 'condition' => 'SELLABLE', 'created_by' => $this->actor->id, 'posted_by' => $this->actor->id,
                'posted_at' => app(Clock::class)->now(),
            ]);
            $location = StockLocation::query()->firstOrCreate(['type' => 'SITE', 'site_id' => $site->id]);
            $movements = $stage === 'COUNT_CORRECTION' ? [[$location, $qty]]
                : ($destination ? [[$transit, '-'.$qty], [$location, $qty]] : [[$location, '-'.$qty], [$transit, $qty]]);
            $this->historicalEvent($eventType, 'TRANSFER_COMPENSATION_POSTING', $posting->id, $movements);
            if ($destination) {
                TransferDiscrepancyLink::query()->create([
                    'transfer_discrepancy_id' => $discrepancy->id, 'type' => 'COMPENSATION_RECEIPT',
                    'source_document_id' => $posting->id, 'source_line_id' => $line->id, 'qty' => $qty,
                ]);
            }
        }
    }

    private function historicalTransfer(string $qty): Transfer
    {
        $transfer = Transfer::factory()->dispatched()->create([
            'source_site_id' => $this->site->id, 'destination_site_id' => $this->destination->id,
            'created_by' => $this->actor->id, 'dispatch_shift_id' => $this->shift,
        ]);
        $line = TransferLine::factory()->create([
            'transfer_id' => $transfer->id, 'lot_id' => $this->lots[0]->id, 'product_id' => $this->product->id,
            'planned_qty' => $qty, 'dispatched_qty' => $qty,
        ]);
        $declared = bcadd($qty, '1', 3);
        $receipt = TransferReceipt::factory()->create([
            'transfer_id' => $transfer->id, 'site_id' => $this->destination->id, 'shift_id' => $this->destinationShift->id,
            'created_by' => $this->actor->id, 'total_declared_qty' => $declared,
            'total_accepted_qty' => $qty, 'total_excess_qty' => '1.000',
        ]);
        $receiptLine = TransferReceiptLine::factory()->excess()->create([
            'transfer_line_id' => $line->id, 'transfer_receipt_id' => $receipt->id,
            'declared_qty' => $declared, 'accepted_qty' => $qty, 'excess_qty' => '1.000',
        ]);
        TransferDiscrepancy::factory()->excess()->create([
            'transfer_receipt_line_id' => $receiptLine->id, 'created_by' => $this->actor->id,
            'declared_qty' => '1.000', 'unresolved_qty' => '1.000',
        ]);
        $transit = StockLocation::factory()->transit()->create(['transfer_id' => $transfer->id]);
        $source = StockLocation::query()->where('site_id', $this->site->id)->sole();
        $destination = StockLocation::query()->firstOrCreate(['type' => 'SITE', 'site_id' => $this->destination->id]);
        $this->historicalEvent('TRANSFER_DISPATCH', 'TRANSFER', $transfer->id, [[$source, '-'.$qty], [$transit, $qty]]);
        $this->historicalEvent('TRANSFER_RECEIPT', 'TRANSFER_RECEIPT', $receipt->id, [[$transit, '-'.$qty], [$destination, $qty]]);

        return $transfer;
    }

    /** @param list<array{StockLocation,string}> $movements */
    private function historicalEvent(string $type, string $sourceType, string $sourceId, array $movements): void
    {
        $event = StockEvent::factory()->create([
            'type' => $type, 'source_document_type' => $sourceType, 'source_document_id' => $sourceId,
            'actor_id' => $this->actor->id, 'posted_at' => app(Clock::class)->now(),
        ]);
        foreach ($movements as $index => [$location, $qty]) {
            $shift = $location->site_id === $this->destination->id ? $this->destinationShift : Shift::query()->findOrFail($this->shift);
            StockMovement::factory()->create([
                'event_id' => $event->id, 'event_type' => $type, 'line_no' => $index + 1, 'location_id' => $location->id,
                'site_id' => $location->site_id ?? $this->site->id, 'location_type' => $location->type,
                'lot_id' => $this->lots[0]->id, 'condition' => 'SELLABLE', 'qty_delta' => $qty,
                'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id,
            ]);
        }
    }
}
