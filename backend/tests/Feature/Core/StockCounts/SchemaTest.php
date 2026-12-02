<?php

namespace Tests\Feature\Core\StockCounts;

use App\Models\Attachment;
use App\Models\InventoryAdjustment;
use App\Models\InventoryAdjustmentLine;
use App\Models\LotCostVersion;
use App\Models\Reason;
use App\Models\Shift;
use App\Models\ShiftCloseCostLot;
use App\Models\ShiftCloseSnapshot;
use App\Models\StockBalance;
use App\Models\StockConditionChangeLine;
use App\Models\StockCount;
use App\Models\StockCountLine;
use App\Models\StockLocation;
use App\Models\WasteDocument;
use App\Models\WasteDocumentLine;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SchemaTest extends TestCase
{
    public function test_frozen_count_allows_only_one_live_count_for_a_shift_and_keeps_cancelled_history(): void
    {
        $count = StockCount::factory()->create(['cutoff_at' => '2026-12-02 08:00:00.123456', 'source_manifest' => [['event_id' => (string) Str::uuid(), 'type' => 'SALE']], 'cutoff_totals' => ['sales_count' => 2]]);
        $this->reject(fn () => StockCount::factory()->create(['shift_id' => $count->shift_id]), 1062);
        $count->update(['status' => 'CANCELLED', 'version' => 2]);
        $next = StockCount::factory()->create(['shift_id' => $count->shift_id, 'cutoff_at' => $count->cutoff_at]);
        $this->assertSame(2, StockCount::query()->where('shift_id', $count->shift_id)->count());
        $this->assertSame('123456', $count->fresh()->cutoff_at->format('u'));
        $this->assertSame($count->cutoff_at->format('Y-m-d H:i:s.u'), $next->cutoff_at->format('Y-m-d H:i:s.u'));
        $this->assertSame(['sales_count' => 2], $count->fresh()->cutoff_totals);
        $this->assertSame('SALE', $count->fresh()->source_manifest[0]['type']);
        $this->assertSame([], $next->source_manifest);
        $this->reject(fn () => $next->update(['site_id' => Shift::factory()->create()->site_id]), 1452);
        $this->reject(fn () => $next->fresh()->update(['status' => 'RETURNED']), 3819);
        $this->reject(fn () => $count->shift->delete(), 1451);
    }

    public function test_generated_count_differences_distinguish_missing_actual_zero_and_new_waste(): void
    {
        $line = $this->bookLine('10.005');
        $this->assertNull($line->fresh()->actual_qty);
        $this->assertNull($line->fresh()->adjustment_qty);
        $this->assertSame('10.005', $line->fresh()->expected_qty);
        $waste = Reason::factory()->create(['type' => 'WASTE']);
        $adjust = Reason::factory()->create(['type' => 'ADJUSTMENT']);
        $line->update(['actual_qty' => '8.005', 'new_waste_qty' => '1.000', 'waste_reason_id' => $waste->id, 'adjustment_reason_id' => $adjust->id]);
        $this->assertSame('9.005', $line->fresh()->expected_qty);
        $this->assertSame('-1.000', $line->fresh()->adjustment_qty);
        $line->update(['actual_qty' => '0']);
        $this->assertSame('0.000', $line->fresh()->actual_qty);
        $this->assertSame('-9.005', $line->fresh()->adjustment_qty);
        $line->update(['actual_qty' => null]);
        $this->assertNull($line->fresh()->adjustment_qty);
        $this->reject(fn () => DB::table('stock_count_lines')->where('id', $line->id)->update(['expected_qty' => '999']), 3105);
    }

    public function test_count_lines_enforce_reasons_positive_verification_balance_identity_and_exact_nonnegative_values(): void
    {
        $line = $this->bookLine('10.000');
        foreach ([['actual_qty' => '-0.001'], ['new_waste_qty' => '-0.001'], ['new_waste_qty' => '10.001'], ['new_waste_qty' => '1.000'], ['actual_qty' => '9.000'], ['book_balance_version' => null], ['book_balance_id' => null], ['condition' => 'OTHER'], ['line_no' => 0]] as $input) {
            $this->reject(fn () => $line->fresh()->update($input), 3819);
        }
        $reason = Reason::factory()->create(['type' => 'ADJUSTMENT']);
        $this->reject(fn () => $line->update(['actual_qty' => '11', 'adjustment_reason_id' => $reason->id]), 3819);
        $line->update(['actual_qty' => '11', 'adjustment_reason_id' => $reason->id, 'verification_note' => 'Đã kiểm tra nguồn/lô có thật']);
        $this->assertSame('1.000', $line->fresh()->adjustment_qty);
        $this->reject(fn () => $line->fresh()->update(['verification_note' => '   ']), 3819);
        $other = StockBalance::factory()->create();
        $this->reject(fn () => $line->fresh()->update(['book_balance_id' => $other->id]), 1452);
        $this->reject(fn () => StockCountLine::factory()->create(['stock_count_id' => $line->stock_count_id, 'lot_id' => $line->lot_id, 'line_no' => 2]), 1062);
        $virtualHold = StockCountLine::factory()->create(['stock_count_id' => $line->stock_count_id, 'lot_id' => $line->lot_id, 'line_no' => 2, 'condition' => 'HOLD']);
        $this->assertSame('0.000', $virtualHold->fresh()->book_qty);
        $this->assertNull($virtualHold->book_balance_id);
        $this->reject(fn () => $virtualHold->update(['book_qty' => '1']), 3819);
    }

    public function test_waste_and_condition_documents_preserve_mathematical_before_and_after_quantities(): void
    {
        $waste = WasteDocumentLine::factory()->create(['qty' => '0.125', 'before_qty' => '1.005', 'after_qty' => '0.880']);
        $this->assertSame('0.880', $waste->fresh()->after_qty);
        foreach ([['qty' => '0'], ['after_qty' => '0.881'], ['before_qty' => '-1'], ['condition' => 'OTHER']] as $input) {
            $this->reject(fn () => $waste->fresh()->update($input), 3819);
        }
        $change = StockConditionChangeLine::factory()->create();
        $this->assertSame('1.000', $change->fresh()->to_after_qty);
        foreach ([['from_after_qty' => '1'], ['to_after_qty' => '2'], ['qty' => '0']] as $input) {
            $this->reject(fn () => $change->fresh()->update($input), 3819);
        }
        $this->reject(fn () => $change->document->update(['to_condition' => 'SELLABLE']), 3819);
        $this->reject(fn () => $change->document->fresh()->update(['reason' => ' ']), 3819);
        $this->reject(fn () => $waste->document->update(['total_qty' => '0']), 3819);
        $this->reject(fn () => $waste->document->fresh()->update(['status' => 'DRAFT']), 3819);
        $this->reject(fn () => $waste->lot->delete(), 1451);
    }

    public function test_count_derived_waste_and_adjustments_reference_one_count_with_matching_scope(): void
    {
        $count = StockCount::factory()->approved()->create();
        $waste = WasteDocument::factory()->create(['shift_id' => $count->shift_id, 'stock_count_id' => $count->id, 'stock_count_version' => $count->version]);
        $this->reject(fn () => WasteDocument::factory()->create(['shift_id' => $count->shift_id, 'stock_count_id' => $count->id, 'stock_count_version' => $count->version]), 1062);
        $this->reject(fn () => $waste->update(['stock_count_version' => null]), 3819);
        $this->reject(fn () => WasteDocument::factory()->create(['stock_count_id' => StockCount::factory()->create()->id, 'stock_count_version' => 1]), 1452);
        $adjustment = InventoryAdjustment::factory()->create(['stock_count_id' => $count->id, 'total_qty_delta' => '0']);
        $this->assertSame('0.000', $adjustment->fresh()->total_qty_delta);
        $this->reject(fn () => InventoryAdjustment::factory()->create(['stock_count_id' => $count->id]), 1062);
        $this->reject(fn () => $count->delete(), 1451);
    }

    public function test_adjustment_lines_are_nonzero_signed_and_positive_adjustments_require_verification(): void
    {
        $line = InventoryAdjustmentLine::factory()->create();
        $this->assertSame('-1.000', $line->fresh()->qty_delta);
        foreach ([['qty_delta' => '0', 'after_qty' => '1'], ['after_qty' => '-1'], ['qty_delta' => '1', 'after_qty' => '2'], ['qty_delta' => '-2', 'after_qty' => '-1']] as $input) {
            $this->reject(fn () => $line->fresh()->update($input), 3819);
        }
        $line->update(['qty_delta' => '1', 'after_qty' => '2', 'verification_note' => 'Nguồn tồn đã được xác minh']);
        $this->assertSame('1.000', $line->fresh()->qty_delta);
        $this->assertSame('2.000', $line->fresh()->after_qty);
    }

    public function test_close_snapshot_freezes_manifest_and_cost_status_without_exposing_cost_money(): void
    {
        $eventId = (string) Str::uuid();
        $snapshot = ShiftCloseSnapshot::factory()->create(['source_manifest' => [['event_id' => $eventId]], 'close_event_ids' => [(string) Str::uuid()], 'cutoff_total_qty' => '10', 'actual_total_qty' => '8', 'new_waste_total_qty' => '1', 'adjustment_total_qty' => '-1', 'closed_at' => '2026-12-02 12:00:00.123456']);
        $this->assertSame($eventId, $snapshot->fresh()->source_manifest[0]['event_id']);
        $this->assertCount(1, $snapshot->fresh()->close_event_ids);
        $this->assertSame('123456', $snapshot->fresh()->closed_at->format('u'));
        $this->reject(fn () => ShiftCloseSnapshot::factory()->create(['stock_count_id' => $snapshot->stock_count_id]), 1062);
        $this->reject(fn () => $snapshot->update(['version' => 2]), 3819);
        $this->reject(fn () => $snapshot->fresh()->update(['actual_total_qty' => '9']), 3819);
        $pending = ShiftCloseCostLot::factory()->create(['shift_close_snapshot_id' => $snapshot->id]);
        $this->assertNull($pending->cost_version_id);
        $version = LotCostVersion::factory()->create(['lot_id' => $pending->lot_id]);
        $pending->update(['cost_status' => 'KNOWN', 'cost_version_id' => $version->id, 'cost_version_number' => $version->version, 'cost_recorded_at' => $version->recorded_at]);
        $this->assertSame(1, $pending->fresh()->cost_version_number);
        $this->reject(fn () => $pending->update(['cost_status' => 'PENDING']), 3819);
        $this->reject(fn () => $pending->fresh()->update(['cost_version_id' => LotCostVersion::factory()->create()->id]), 1452);
        $columns = DB::getSchemaBuilder()->getColumnListing('shift_close_cost_lots');
        $this->assertNotContains('unit_cost', $columns);
        $this->assertNotContains('profit', $columns);
    }

    public function test_attachment_binding_is_a_paired_allowlisted_private_source_reference(): void
    {
        $image = Attachment::factory()->create();
        $this->reject(fn () => $image->update(['bound_source_type' => 'WASTE_DOCUMENT']), 3819);
        $this->reject(fn () => $image->fresh()->update(['bound_source_id' => (string) Str::uuid()]), 3819);
        $this->reject(fn () => $image->fresh()->update(['bound_source_type' => 'CUSTOM', 'bound_source_id' => (string) Str::uuid()]), 3819);
        $image->update(['bound_source_type' => 'STOCK_COUNT', 'bound_source_id' => (string) Str::uuid()]);
        $this->assertSame('STOCK_COUNT', $image->fresh()->getAttribute('bound_source_type'));
    }

    public function test_mysql_metadata_keeps_all_ten_tables_uuid_ascii_bin_datetime6_exact_qty_and_restrict_references(): void
    {
        foreach (['waste_documents', 'waste_document_lines', 'stock_condition_changes', 'stock_condition_change_lines', 'stock_counts', 'stock_count_lines', 'inventory_adjustments', 'inventory_adjustment_lines', 'shift_close_snapshots', 'shift_close_cost_lots'] as $table) {
            $this->assertSame('InnoDB', DB::selectOne('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$table])->ENGINE);
            foreach (DB::select('SELECT COLUMN_NAME, DATA_TYPE, CHARACTER_MAXIMUM_LENGTH, COLLATION_NAME, DATETIME_PRECISION, NUMERIC_PRECISION, NUMERIC_SCALE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$table]) as $column) {
                if ($column->COLUMN_NAME === 'id' || str_ends_with($column->COLUMN_NAME, '_id') || str_ends_with($column->COLUMN_NAME, '_by')) {
                    $this->assertSame('char', $column->DATA_TYPE);
                    $this->assertSame(36, $column->CHARACTER_MAXIMUM_LENGTH);
                    $this->assertSame('ascii_bin', $column->COLLATION_NAME);
                }
                if (str_ends_with($column->COLUMN_NAME, '_at')) {
                    $this->assertSame('datetime', $column->DATA_TYPE);
                    $this->assertSame(6, $column->DATETIME_PRECISION);
                }
                if ($column->DATA_TYPE === 'decimal') {
                    $this->assertSame($column->COLUMN_NAME === 'cutoff_sales_amount' ? 20 : 18, $column->NUMERIC_PRECISION);
                    $this->assertSame($column->COLUMN_NAME === 'cutoff_sales_amount' ? 0 : 3, $column->NUMERIC_SCALE);
                }
            }
            foreach (DB::select('SELECT DELETE_RULE, UPDATE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$table]) as $rule) {
                $this->assertSame('RESTRICT', $rule->DELETE_RULE);
                $this->assertSame('RESTRICT', $rule->UPDATE_RULE);
            }
        }
    }

    private function bookLine(string $quantity): StockCountLine
    {
        $count = StockCount::factory()->create();
        $location = StockLocation::factory()->create(['site_id' => $count->site_id]);
        $balance = StockBalance::factory()->create(['location_id' => $location->id, 'qty' => $quantity]);

        return StockCountLine::factory()->create(['stock_count_id' => $count->id, 'lot_id' => $balance->lot_id, 'book_qty' => $quantity, 'book_balance_id' => $balance->id, 'book_balance_version' => $balance->version]);
    }

    private function reject(Closure $write, int $errno): void
    {
        try {
            $write();
            $this->fail('MySQL must reject an invalid stock-count record.');
        } catch (QueryException $error) {
            $this->assertSame($errno, (int) ($error->errorInfo[1] ?? 0), $error->getMessage());
        }
    }
}
