<?php

namespace Tests\Feature\Core\Inventory;

use App\Models\BusinessPeriod;
use App\Models\Lot;
use App\Models\LotCostVersion;
use App\Models\OpeningBalance;
use App\Models\OpeningBalanceLine;
use App\Models\Shift;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\StockEvent;
use App\Models\StockLocation;
use App\Models\StockMovement;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SchemaTest extends TestCase
{
    public function test_only_one_posted_opening_per_site_but_multiple_drafts_and_explicit_zero_are_valid(): void
    {
        $site = Site::factory()->create();
        OpeningBalance::factory()->count(2)->create(['site_id' => $site->id]);
        $posted = OpeningBalance::factory()->posted()->create(['site_id' => $site->id]);
        $this->assertSame('0.000', $posted->total_qty);
        $this->assertSame('0.000', $posted->counted_total_qty);
        $this->assertSame($site->id, DB::table('opening_balances')->where('id', $posted->id)->value('posted_site_id'));
        $this->assertDatabaseRejects(fn () => OpeningBalance::factory()->posted()->create(['site_id' => $site->id]), 1062);
        $this->assertDatabaseRejects(fn () => OpeningBalance::factory()->posted()->create(['total_qty' => '1.000', 'counted_total_qty' => '2.000']), 3819);
        $this->assertDatabaseRejects(fn () => OpeningBalance::factory()->posted()->create(['count_confirmed' => false]), 3819);
        $draft = OpeningBalance::factory()->create(['draft_lines' => [['quantity' => '12.350']]]);
        $this->assertSame([['quantity' => '12.350']], $draft->fresh()->draft_lines);
    }

    public function test_opening_source_is_exclusive_and_cost_pointer_must_belong_to_its_own_lot(): void
    {
        $lot = Lot::factory()->create();
        $this->assertDatabaseRejects(fn () => $lot->fresh()->update(['opening_balance_id' => null]), 3819);
        $this->assertDatabaseRejects(fn () => $lot->fresh()->update(['origin_receipt_line_id' => (string) Str::uuid()]), 3819);
        $other = Lot::factory()->create();
        $version = LotCostVersion::factory()->create(['lot_id' => $other->id, 'unit_cost' => '0.0000']);
        $this->assertDatabaseRejects(fn () => $lot->fresh()->update(['cost_status' => 'KNOWN', 'current_cost_version_id' => $version->id]), 1452);
        $this->assertDatabaseRejects(fn () => LotCostVersion::factory()->create(['lot_id' => $other->id, 'version' => 1]), 1062);
        $other->update(['cost_status' => 'KNOWN', 'current_cost_version_id' => $version->id]);
        $this->assertSame('0.0000', $other->fresh()->currentCostVersion->unit_cost);
        $this->assertDatabaseRejects(fn () => $version->delete(), 1451);
        $this->assertDatabaseRejects(fn () => LotCostVersion::factory()->create(['unit_cost' => '-0.0001']), 3819);
    }

    public function test_opening_line_is_unique_by_lot_condition_positive_and_allows_unknown_cost(): void
    {
        $line = OpeningBalanceLine::factory()->create();
        $this->assertSame('12.350', $line->qty);
        $this->assertNull($line->unit_cost);
        $this->assertDatabaseRejects(fn () => OpeningBalanceLine::factory()->create(['opening_balance_id' => $line->opening_balance_id, 'lot_id' => $line->lot_id, 'line_no' => 2]), 1062);
        OpeningBalanceLine::factory()->create(['opening_balance_id' => $line->opening_balance_id, 'lot_id' => $line->lot_id, 'condition' => 'HOLD', 'line_no' => 2, 'unit_cost' => '0.0000']);
        $this->assertDatabaseRejects(fn () => OpeningBalanceLine::factory()->create(['qty' => '0.000']), 3819);
        $this->assertDatabaseRejects(fn () => OpeningBalanceLine::factory()->create(['qty' => '-1.000']), 3819);
        $this->assertDatabaseRejects(fn () => OpeningBalanceLine::factory()->create(['condition' => 'sellable']), 3819);
    }

    public function test_same_opening_lot_can_be_shared_between_sites_but_each_balance_tuple_is_unique_and_nonnegative(): void
    {
        $lot = Lot::factory()->create();
        $first = StockBalance::factory()->create(['lot_id' => $lot->id, 'qty' => '12.350']);
        $second = StockBalance::factory()->create(['lot_id' => $lot->id, 'qty' => '2.000']);
        $this->assertNotSame($first->location_id, $second->location_id);
        $this->assertSame($first->lot_id, $second->lot_id);
        $this->assertSame('12.350', $first->fresh()->qty);
        $this->assertDatabaseRejects(fn () => StockBalance::factory()->create(['location_id' => $first->location_id, 'lot_id' => $lot->id]), 1062);
        $this->assertDatabaseRejects(fn () => $second->fresh()->update(['qty' => '-0.001']), 3819);
        $this->assertDatabaseRejects(fn () => StockLocation::factory()->create(['site_id' => $first->location->site_id]), 1062);
        $this->assertDatabaseRejects(fn () => StockLocation::factory()->create(['type' => 'TRANSIT']), 3819);
    }

    public function test_event_key_source_and_movement_line_are_independently_unique(): void
    {
        $event = StockEvent::factory()->create();
        $this->assertDatabaseRejects(fn () => StockEvent::factory()->create(['idempotency_key' => $event->idempotency_key]), 1062);
        $this->assertDatabaseRejects(fn () => StockEvent::factory()->create(['type' => $event->type, 'source_document_type' => $event->source_document_type, 'source_document_id' => $event->source_document_id]), 1062);
        $movement = StockMovement::factory()->create(['event_id' => $event->id]);
        $this->assertDatabaseRejects(fn () => StockMovement::factory()->create(['event_id' => $event->id, 'line_no' => $movement->line_no]), 1062);
        $this->assertDatabaseRejects(fn () => $event->delete(), 1451);
    }

    public function test_signed_movement_enforces_event_site_shift_period_and_location_composites(): void
    {
        $shift = Shift::factory()->create();
        $location = StockLocation::factory()->create(['site_id' => $shift->site_id]);
        $event = StockEvent::factory()->create(['type' => 'INVENTORY_ADJUSTMENT', 'source_document_type' => 'SCHEMA_FIXTURE']);
        $movement = StockMovement::factory()->create(['event_id' => $event->id, 'event_type' => $event->type, 'site_id' => $shift->site_id, 'location_id' => $location->id,
            'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id, 'qty_delta' => '-12.350']);
        $this->assertSame('-12.350', $movement->fresh()->qty_delta);
        $this->assertDatabaseRejects(fn () => $movement->fresh()->update(['business_period_id' => BusinessPeriod::factory()->create()->id]), 1452);
        $this->assertDatabaseRejects(fn () => $movement->fresh()->update(['site_id' => Site::factory()->create()->id]), 1452);
        $this->assertDatabaseRejects(fn () => $movement->fresh()->update(['location_id' => StockLocation::factory()->create()->id]), 1452);
        $this->assertDatabaseRejects(fn () => $movement->fresh()->update(['event_type' => 'SALE']), 1452);
        $this->assertDatabaseRejects(fn () => $movement->fresh()->update(['shift_id' => null]), 3819);
        $this->assertDatabaseRejects(fn () => $movement->fresh()->update(['qty_delta' => '0.000']), 3819);
        $this->assertDatabaseRejects(fn () => $shift->delete(), 1451);
        $opening = StockMovement::factory()->create();
        $this->assertNull($opening->shift_id);
        $this->assertNull($opening->business_period_id);
    }

    public function test_mysql_metadata_has_enforced_checks_stored_opening_slot_exact_decimals_uuid_and_datetime6(): void
    {
        $tables = ['opening_balances', 'opening_balance_lines', 'lots', 'lot_cost_versions', 'stock_locations', 'stock_balances', 'stock_events', 'stock_movements'];
        foreach ($tables as $table) {
            foreach (DB::select('SELECT COLUMN_NAME, DATA_TYPE, COLUMN_TYPE, CHARACTER_MAXIMUM_LENGTH, COLLATION_NAME, DATETIME_PRECISION, NUMERIC_PRECISION, NUMERIC_SCALE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$table]) as $column) {
                if ($column->COLUMN_NAME === 'id' || str_ends_with($column->COLUMN_NAME, '_id') || in_array($column->COLUMN_NAME, ['created_by', 'posted_by', 'recorded_by'], true)) {
                    $this->assertSame('char', $column->DATA_TYPE, $table.'.'.$column->COLUMN_NAME);
                    $this->assertSame(36, $column->CHARACTER_MAXIMUM_LENGTH);
                    $this->assertSame('ascii_bin', $column->COLLATION_NAME);
                }
                if (str_ends_with($column->COLUMN_NAME, '_at')) {
                    $this->assertSame('datetime', $column->DATA_TYPE, $table.'.'.$column->COLUMN_NAME);
                    $this->assertSame(6, $column->DATETIME_PRECISION);
                }
                if ($column->DATA_TYPE === 'decimal') {
                    $this->assertSame(18, $column->NUMERIC_PRECISION);
                    $this->assertSame($column->COLUMN_NAME === 'unit_cost' ? 4 : 3, $column->NUMERIC_SCALE);
                    $this->assertStringNotContainsString('unsigned', $column->COLUMN_TYPE);
                }
            }
        }
        $generated = DB::selectOne("SELECT EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'opening_balances' AND COLUMN_NAME = 'posted_site_id'");
        $this->assertStringContainsString('STORED GENERATED', $generated->EXTRA);
        foreach ($tables as $table) {
            $checks = DB::select("SELECT ENFORCED FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_TYPE = 'CHECK'", [$table]);
            $this->assertNotEmpty($checks, $table);
            foreach ($checks as $check) {
                $this->assertSame('YES', $check->ENFORCED);
            }
            foreach (DB::select('SELECT DELETE_RULE, UPDATE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$table]) as $rule) {
                $this->assertSame('RESTRICT', $rule->DELETE_RULE);
                $this->assertSame('RESTRICT', $rule->UPDATE_RULE);
            }
        }
    }

    private function assertDatabaseRejects(Closure $write, int $errno): void
    {
        try {
            $write();
            $this->fail('MySQL must reject an invalid schema write.');
        } catch (QueryException $exception) {
            $this->assertSame($errno, (int) ($exception->errorInfo[1] ?? 0), $exception->getMessage());
        }
    }
}
