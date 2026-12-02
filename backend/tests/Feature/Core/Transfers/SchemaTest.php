<?php

namespace Tests\Feature\Core\Transfers;

use App\Models\Product;
use App\Models\Shift;
use App\Models\StockCountPhysicalLot;
use App\Models\StockEvent;
use App\Models\StockLocation;
use App\Models\StockMovement;
use App\Models\Transfer;
use App\Models\TransferDiscrepancy;
use App\Models\TransferDiscrepancyLink;
use App\Models\TransferInspectionLine;
use App\Models\TransferLine;
use App\Models\TransferReceipt;
use App\Models\TransferReceiptAllocation;
use App\Models\TransferReceiptLine;
use App\Models\TransferTransitWaste;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SchemaTest extends TestCase
{
    public function test_transfer_header_distinguishes_draft_dispatch_cancel_and_endpoint_shift_scope(): void
    {
        $draft = Transfer::factory()->create();
        $this->reject(fn () => $draft->update(['destination_site_id' => $draft->source_site_id]), 3819);
        foreach ([['status' => 'IN_TRANSIT'], ['version' => 0], ['status' => 'CANCELLED'], ['dispatched_at' => now()]] as $changes) {
            $this->reject(fn () => $draft->fresh()->update($changes), 3819);
        }
        $sent = Transfer::factory()->dispatched()->create();
        $other = Shift::factory()->create();
        $this->assertSame($sent->source_site_id, $sent->dispatchShift->site_id);
        $this->assertSame($sent->dispatch_business_period_id, $sent->dispatchPeriod->id);
        $this->reject(fn () => $sent->update(['dispatch_shift_id' => $other->id]), 1452);
        $this->reject(fn () => $sent->fresh()->update(['dispatched_version' => 3]), 3819);
        $sent->fresh()->update(['status' => 'POSTING']);
        $this->assertSame('POSTING', $sent->fresh()->status);
        $this->reject(fn () => $sent->sourceSite->delete(), 1451);
    }

    public function test_original_lines_and_receipts_cannot_cross_lot_product_destination_shift_period_or_business_reference(): void
    {
        $line = TransferLine::factory()->create();
        $this->reject(fn () => $line->update(['product_id' => Product::factory()->create()->id]), 1452);
        foreach ([['planned_qty' => '0'], ['dispatched_qty' => '0'], ['line_no' => 0]] as $changes) {
            $this->reject(fn () => $line->fresh()->update($changes), 3819);
        }
        $this->reject(fn () => TransferLine::factory()->create(['transfer_id' => $line->transfer_id, 'lot_id' => $line->lot_id, 'line_no' => 2]), 1062);
        $receipt = TransferReceipt::factory()->create(['transfer_id' => $line->transfer_id]);
        $other = Shift::factory()->create();
        $this->assertSame($receipt->transfer->destination_site_id, $receipt->site_id);
        $this->reject(fn () => $receipt->update(['site_id' => $other->site_id, 'shift_id' => $other->id, 'business_period_id' => $other->business_period_id]), 1452);
        $this->reject(fn () => $receipt->fresh()->update(['shift_id' => $other->id]), 1452);
        foreach ([['status' => 'DRAFT'], ['version' => 2], ['source_fingerprint' => str_repeat('g', 64)], ['total_declared_qty' => '2'], ['total_accepted_qty' => '-1'], ['receipt_ref' => '']] as $changes) {
            $this->reject(fn () => $receipt->fresh()->update($changes), 3819);
        }
        $this->reject(fn () => TransferReceipt::factory()->create(['transfer_id' => $receipt->transfer_id, 'receipt_ref' => $receipt->receipt_ref]), 1062);
    }

    public function test_one_weighing_has_distinct_sellable_hold_allocations_without_repeating_declared_quantity(): void
    {
        $line = TransferReceiptLine::factory()->excess()->create(['declared_qty' => '21', 'accepted_qty' => '20', 'excess_qty' => '1']);
        $first = TransferReceiptAllocation::factory()->create(['transfer_receipt_line_id' => $line->id, 'qty' => '12']);
        TransferReceiptAllocation::factory()->create(['transfer_receipt_line_id' => $line->id, 'line_no' => 2, 'condition' => 'HOLD', 'qty' => '8']);
        $this->assertSame('20.000', $line->allocations()->sum('qty'));
        $this->assertSame('21.000', $line->fresh()->declared_qty);
        $this->assertSame(1, TransferReceiptLine::query()->where('transfer_receipt_id', $line->transfer_receipt_id)->count());
        $this->reject(fn () => TransferReceiptAllocation::factory()->create(['transfer_receipt_line_id' => $line->id, 'line_no' => 3]), 1062);
        $this->reject(fn () => $first->update(['condition' => 'TRANSIT']), 3819);
        $this->reject(fn () => $first->fresh()->update(['qty' => '0']), 3819);
        $other = TransferReceiptLine::factory()->create();
        $this->reject(fn () => $line->update(['transfer_receipt_id' => $other->transfer_receipt_id, 'line_no' => 2]), 1452);
        $this->reject(fn () => $line->fresh()->update(['lot_id' => $other->lot_id]), 1452);
        $this->reject(fn () => $line->fresh()->update(['observed_location' => null]), 3819);
        $this->reject(fn () => $line->fresh()->update(['accepted_qty' => '21']), 3819);
    }

    public function test_short_and_excess_use_typed_persisted_sources_and_inspection_needs_no_stock_event(): void
    {
        $short = TransferDiscrepancy::factory()->create();
        $extra = TransferDiscrepancy::factory()->excess()->create();
        $this->assertSame($short->transfer_line_id, $short->inspectionLine->transfer_line_id);
        $this->assertNull($short->transfer_receipt_line_id);
        $this->assertSame($extra->transfer_line_id, $extra->receiptLine->transfer_line_id);
        $this->assertSame(0, StockEvent::query()->count());
        $this->reject(fn () => $short->update(['type' => 'EXCESS']), 3819);
        $this->reject(fn () => $extra->update(['observed_location' => ' ']), 3819);
        $this->reject(fn () => $extra->fresh()->update(['transfer_receipt_line_id' => null]), 3819);
        $this->reject(fn () => $short->inspectionLine->update(['short_qty' => '2']), 3819);
        $this->reject(fn () => $short->inspectionLine->fresh()->update(['free_qty' => '2']), 3819);
        $other = TransferInspectionLine::factory()->create();
        $this->reject(fn () => $short->inspectionLine->fresh()->update(['transfer_inspection_id' => $other->transfer_inspection_id, 'line_no' => 2]), 1452);
        $this->reject(fn () => $short->inspectionLine->inspection->update(['version' => 2]), 3819);
        $this->reject(fn () => $short->inspectionLine->inspection->fresh()->update(['source_fingerprint' => 'invalid']), 3819);
    }

    public function test_discrepancy_progress_links_and_transit_waste_enforce_exact_origin_and_shift(): void
    {
        $link = TransferDiscrepancyLink::factory()->create();
        $short = $link->discrepancy;
        foreach ([['unresolved_qty' => '-0.001'], ['unresolved_qty' => '1.001'], ['status' => 'RESOLVED'], ['version' => 0], ['reason' => ' ']] as $changes) {
            $this->reject(fn () => $short->fresh()->update($changes), 3819);
        }
        $short->fresh()->update(['unresolved_qty' => '0', 'status' => 'RESOLVED', 'version' => 2]);
        $this->assertSame('1.000', $short->fresh()->declared_qty);
        $this->reject(fn () => TransferDiscrepancyLink::factory()->create(['transfer_discrepancy_id' => $link->transfer_discrepancy_id,
            'type' => $link->type, 'source_document_id' => $link->source_document_id, 'source_line_id' => $link->source_line_id]), 1062);
        $this->reject(fn () => $link->update(['qty' => '0']), 3819);
        $this->reject(fn () => $link->fresh()->update(['type' => 'ARBITRARY_SOURCE']), 3819);
        $waste = TransferTransitWaste::query()->findOrFail($link->source_document_id);
        $extra = TransferDiscrepancy::factory()->excess()->create();
        $this->assertSame($waste->responsibility_site_id, $waste->shift->site_id);
        $this->reject(fn () => $waste->update(['discrepancy_id' => $extra->id]), 1452);
        $other = Shift::factory()->create();
        $this->reject(fn () => $waste->fresh()->update(['shift_id' => $other->id]), 1452);
        foreach ([['qty' => '0'], ['version' => 2], ['status' => 'DRAFT'], ['source_fingerprint' => 'bad']] as $changes) {
            $this->reject(fn () => $waste->fresh()->update($changes), 3819);
        }
        $this->reject(fn () => $short->delete(), 1451);
    }

    public function test_transit_has_no_fake_site_but_ledger_retains_responsible_shift_and_site_location_fk(): void
    {
        $transfer = Transfer::factory()->dispatched()->create();
        $line = TransferLine::factory()->create(['transfer_id' => $transfer->id]);
        $transit = StockLocation::query()->create(['type' => 'TRANSIT', 'site_id' => null, 'transfer_id' => $transfer->id]);
        $this->assertNull($transit->fresh()->site_id);
        $this->reject(fn () => StockLocation::query()->create(['type' => 'TRANSIT', 'site_id' => null, 'transfer_id' => $transfer->id]), 1062);
        $this->reject(fn () => $transit->update(['site_id' => $transfer->source_site_id]), 3819);
        $this->reject(fn () => $transit->fresh()->update(['type' => 'SITE']), 3819);
        $event = StockEvent::factory()->create(['type' => 'TRANSFER_DISPATCH', 'source_document_type' => 'TRANSFER', 'source_document_id' => $transfer->id]);
        $data = ['event_id' => $event->id, 'event_type' => $event->type, 'line_no' => 1, 'site_id' => $transfer->source_site_id,
            'location_id' => $transit->id, 'location_type' => 'TRANSIT', 'lot_id' => $line->lot_id, 'condition' => 'SELLABLE', 'qty_delta' => '20',
            'shift_id' => $transfer->dispatch_shift_id, 'business_period_id' => $transfer->dispatch_business_period_id];
        $movement = StockMovement::query()->create($data);
        $this->assertSame($transfer->source_site_id, $movement->fresh()->site_id);
        $this->assertNull(DB::table('stock_movements')->where('id', $movement->id)->value('site_location_id'));
        $this->reject(fn () => $movement->update(['location_type' => 'SITE']), 1452);
        $site = StockLocation::query()->firstOrCreate(['site_id' => $transfer->source_site_id], ['type' => 'SITE']);
        $this->reject(fn () => $movement->fresh()->update(['location_id' => $site->id]), 1452);
        $siteMovement = StockMovement::query()->create([...$data, 'line_no' => 2, 'location_id' => $site->id, 'location_type' => 'SITE', 'qty_delta' => '-20']);
        $this->assertSame($site->id, DB::table('stock_movements')->where('id', $siteMovement->id)->value('site_location_id'));
        $other = Shift::factory()->create();
        $this->reject(fn () => $siteMovement->update(['site_id' => $other->site_id, 'shift_id' => $other->id, 'business_period_id' => $other->business_period_id]), 1452);
    }

    public function test_physical_lot_is_count_site_scoped_and_confirmation_requires_a_valid_frozen_exclusion(): void
    {
        $physical = StockCountPhysicalLot::factory()->create();
        $this->assertNull($physical->physical_qty);
        $this->assertFalse($physical->separation_confirmed);
        $this->assertSame($physical->site_id, $physical->stockCount->site_id);
        foreach ([['excluded_qty' => '0'], ['physical_qty' => '0.999'], ['separation_confirmed' => true]] as $changes) {
            $this->reject(fn () => $physical->fresh()->update($changes), 3819);
        }
        $physical->fresh()->update(['physical_qty' => '21', 'separation_confirmed' => true]);
        $this->assertSame('21.000', $physical->fresh()->physical_qty);
        $this->assertSame('1.000', $physical->fresh()->excluded_qty);
        $this->reject(fn () => StockCountPhysicalLot::factory()->create(['stock_count_id' => $physical->stock_count_id, 'lot_id' => $physical->lot_id]), 1062);
        $this->reject(fn () => $physical->fresh()->update(['site_id' => Shift::factory()->create()->site_id]), 1452);
    }

    public function test_m07_metadata_uses_decimal3_uuid_datetime6_and_restrict_keys(): void
    {
        foreach (['transfers', 'transfer_lines', 'transfer_receipts', 'transfer_receipt_lines', 'transfer_receipt_allocations', 'transfer_inspections',
            'transfer_inspection_lines', 'transfer_discrepancies', 'transfer_discrepancy_links', 'transfer_transit_wastes', 'stock_count_physical_lots'] as $table) {
            $this->assertSame('InnoDB', DB::selectOne('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$table])->ENGINE);
            foreach (DB::select('SELECT COLUMN_NAME, DATA_TYPE, CHARACTER_MAXIMUM_LENGTH, COLLATION_NAME, DATETIME_PRECISION, NUMERIC_PRECISION, NUMERIC_SCALE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$table]) as $column) {
                if ($column->COLUMN_NAME === 'id' || str_ends_with($column->COLUMN_NAME, '_id')) {
                    $this->assertSame('char', $column->DATA_TYPE);
                    $this->assertSame(36, $column->CHARACTER_MAXIMUM_LENGTH);
                    $this->assertSame('ascii_bin', $column->COLLATION_NAME);
                }
                if (str_ends_with($column->COLUMN_NAME, '_at')) {
                    $this->assertSame('datetime', $column->DATA_TYPE);
                    $this->assertSame(6, $column->DATETIME_PRECISION);
                }
                if ($column->DATA_TYPE === 'decimal') {
                    $this->assertSame(18, $column->NUMERIC_PRECISION);
                    $this->assertSame(3, $column->NUMERIC_SCALE);
                }
            }
            foreach (DB::select('SELECT DELETE_RULE, UPDATE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$table]) as $rule) {
                $this->assertSame('RESTRICT', $rule->DELETE_RULE);
                $this->assertSame('RESTRICT', $rule->UPDATE_RULE);
            }
        }
        $receipt = TransferReceipt::factory()->create(['posted_at' => '2026-12-02 03:04:05.123456']);
        $this->assertSame('123456', $receipt->fresh()->posted_at->format('u'));
        $this->assertSame('1.000', $receipt->fresh()->total_accepted_qty);
    }

    private function reject(Closure $write, int $errno): void
    {
        try {
            $write();
            $this->fail('MySQL must reject an invalid M07 source.');
        } catch (QueryException $error) {
            $this->assertSame($errno, (int) ($error->errorInfo[1] ?? 0), $error->getMessage());
        }
    }
}
