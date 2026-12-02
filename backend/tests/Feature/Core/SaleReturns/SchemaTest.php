<?php

namespace Tests\Feature\Core\SaleReturns;

use App\Models\Lot;
use App\Models\Reason;
use App\Models\SaleCorrection;
use App\Models\SaleCorrectionLine;
use App\Models\SaleGroup;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\SaleReturnLine;
use App\Models\Shift;
use App\Models\WasteDocument;
use App\Models\WasteDocumentLine;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SchemaTest extends TestCase
{
    public function test_headers_enforce_posted_version_money_approval_and_one_void_per_sale(): void
    {
        $void = SaleCorrection::factory()->create();
        foreach ([['version' => 2], ['status' => 'DRAFT'], ['confirmed_not_delivered' => null], ['confirmed_not_delivered' => false], ['effective_void_amount' => '-1'], ['base_void_amount' => null], ['total_revenue_delta' => '0'], ['source_fingerprint' => str_repeat('g', 64)]] as $changes) {
            $this->reject(fn () => $void->fresh()->update($changes), 3819);
        }
        $this->reject(fn () => SaleCorrection::factory()->create(['sale_id' => $void->sale_id]), 1062);
        $price = SaleCorrection::factory()->price()->create(['sale_id' => $void->sale_id]);
        $this->assertNull($price->fresh()->confirmed_not_delivered);
        $this->reject(fn () => $price->update(['approved_by' => null]), 3819);
        $this->assertSame('POSTED', $void->sale->status);
        $this->assertSame(1, $void->sale->version);
        $return = SaleReturn::factory()->create();
        foreach ([['version' => 2], ['status' => 'DRAFT'], ['total_qty' => '0'], ['total_effective_amount' => '-1'], ['price_reversal_delta' => '1'], ['financial_status' => 'PAID'], ['reason' => '   ']] as $changes) {
            $this->reject(fn () => $return->fresh()->update($changes), 3819);
        }
        $return->update(['status' => 'POSTING']);
        $return->update(['status' => 'POSTED']);
        $this->assertSame(1, $return->fresh()->version);
    }

    public function test_header_site_sale_shift_and_period_cannot_cross_scope(): void
    {
        $return = SaleReturn::factory()->create();
        $other = Shift::factory()->create();
        $this->reject(fn () => $return->update(['site_id' => $other->site_id]), 1452);
        $this->reject(fn () => $return->fresh()->update(['shift_id' => $other->id]), 1452);
        $this->reject(fn () => $return->fresh()->update(['business_period_id' => $other->business_period_id]), 1452);
        $this->reject(fn () => $return->sale->delete(), 1451);
        $correction = SaleCorrection::factory()->price()->create();
        $this->reject(fn () => $correction->update(['site_id' => $other->site_id]), 1452);
        $this->reject(fn () => $correction->fresh()->update(['shift_id' => $other->id]), 1452);
        $this->assertSame($return->fresh()->site_id, $return->sale->site_id);
    }

    public function test_correction_parent_and_item_must_be_the_same_sale_not_only_same_type(): void
    {
        $line = SaleCorrectionLine::factory()->create();
        $other = SaleItem::factory()->create();
        $this->reject(fn () => SaleCorrectionLine::factory()->create(['sale_item_id' => $other->id, 'sale_correction_id' => $line->sale_correction_id, 'line_no' => 2]), 1452);
        $this->reject(fn () => $line->update(['sale_id' => $other->sale_id]), 1452);
        $this->reject(fn () => $line->fresh()->update(['lot_id' => $other->lot_id]), 1452);
        $this->reject(fn () => $line->fresh()->update(['correction_type' => 'VOID']), 3819);
        $this->reject(fn () => $line->item->delete(), 1451);
        $this->assertSame($line->fresh()->sale_id, $line->correction->sale_id);
    }

    public function test_price_basis_chain_identity_versions_and_exact_remainder_are_enforced(): void
    {
        $first = SaleCorrectionLine::factory()->create();
        $secondHeader = SaleCorrection::factory()->price()->create(['sale_id' => $first->sale_id]);
        $second = SaleCorrectionLine::factory()->create(['sale_item_id' => $first->sale_item_id, 'sale_correction_id' => $secondHeader->id,
            'basis_version' => 2, 'previous_basis_id' => $first->id]);
        $this->assertSame($first->id, $second->previousBasis->id);
        $other = SaleCorrectionLine::factory()->create();
        $this->reject(fn () => $second->update(['previous_basis_id' => $other->id]), 1452);
        $this->reject(fn () => $second->fresh()->update(['basis_version' => 1]), 1062);
        foreach ([['target_remaining_amount' => '-1'], ['amount_delta' => '1'], ['exact_amount' => '14999.9999999'], ['rounding_allocation' => '2'], ['eligible_qty' => '0'], ['qty' => '1'], ['basis_version' => null]] as $changes) {
            $this->reject(fn () => $second->fresh()->update($changes), 3819);
        }
        $this->assertSame('15000.0000000', $second->fresh()->exact_amount);
    }

    public function test_void_line_is_not_a_price_basis_and_cannot_be_referenced_as_one(): void
    {
        $price = SaleCorrectionLine::factory()->create();
        $header = SaleCorrection::factory()->create(['sale_id' => $price->sale_id]);
        $void = SaleCorrectionLine::query()->create(['sale_correction_id' => $header->id, 'sale_id' => $price->sale_id,
            'sale_group_id' => $price->sale_group_id, 'sale_item_id' => $price->sale_item_id, 'lot_id' => $price->lot_id,
            'product_id' => $price->product_id, 'line_no' => 1, 'correction_type' => 'VOID', 'qty' => '1',
            'allocated_original_amount' => '15000', 'effective_void_amount' => '15000', 'linked_void_delta' => '0', 'price_basis_id' => $price->id]);
        $this->assertSame($price->id, $void->priceBasis->id);
        $this->reject(fn () => $void->update(['basis_version' => 3]), 3819);
        $return = SaleReturnLine::factory()->create(['sale_item_id' => $price->sale_item_id]);
        $this->reject(fn () => $return->update(['price_basis_id' => $void->id]), 1452);
        $other = SaleCorrectionLine::factory()->create();
        $this->reject(fn () => $return->fresh()->update(['price_basis_id' => $other->id]), 1452);
    }

    public function test_mixed_dispositions_of_one_item_are_distinct_and_preserve_conditions_and_money(): void
    {
        $first = SaleReturnLine::factory()->create(['qty' => '0.250', 'original_returned_qty_after' => '0.250', 'basis_consumed_after' => '0.250', 'allocated_return_amount' => '3750', 'effective_return_amount' => '3750']);
        $second = SaleReturnLine::factory()->create(['sale_return_id' => $first->sale_return_id, 'sale_item_id' => $first->sale_item_id,
            'line_no' => 2, 'disposition' => 'HOLD', 'condition' => 'HOLD', 'qty' => '0.250', 'original_returned_qty_before' => '0.250', 'original_returned_qty_after' => '0.500',
            'basis_consumed_before' => '0.250', 'basis_consumed_after' => '0.500', 'allocated_return_amount' => '3750', 'effective_return_amount' => '3750']);
        $third = SaleReturnLine::factory()->create(['sale_return_id' => $first->sale_return_id, 'sale_item_id' => $first->sale_item_id,
            'line_no' => 3, 'disposition' => 'DESTROY', 'condition' => 'HOLD', 'qty' => '0.500', 'original_returned_qty_before' => '0.500', 'original_returned_qty_after' => '1.000',
            'basis_consumed_before' => '0.500', 'basis_consumed_after' => '1.000', 'allocated_return_amount' => '7500', 'effective_return_amount' => '7500',
            'waste_reason_id' => Reason::factory()->create(['type' => 'WASTE'])->id]);
        $this->assertSame(3, $first->document->lines()->count());
        $this->assertSame('1.000', $first->document->lines()->sum('qty'));
        $this->assertSame('15000', $first->document->lines()->sum('allocated_return_amount'));
        $this->assertSame('WASTE', $third->wasteReason->type);
        $this->reject(fn () => $second->update(['condition' => 'SELLABLE']), 3819);
        $this->reject(fn () => $third->update(['waste_reason_id' => null]), 3819);
        $this->reject(fn () => SaleReturnLine::factory()->create(['sale_item_id' => $first->sale_item_id, 'sale_return_id' => $first->sale_return_id, 'line_no' => 4]), 1062);
        $this->reject(fn () => $first->update(['original_returned_qty_after' => '0.251']), 3819);
        $this->reject(fn () => $first->fresh()->update(['linked_revenue_delta' => '1']), 3819);
    }

    public function test_return_lines_cannot_cross_parent_sale_location_or_original_lot(): void
    {
        $line = SaleReturnLine::factory()->create();
        $other = SaleReturnLine::factory()->create();
        $this->reject(fn () => $line->update(['sale_return_id' => $other->sale_return_id, 'line_no' => 2]), 1452);
        $this->reject(fn () => $line->fresh()->update(['sale_id' => $other->sale_id]), 1452);
        $this->reject(fn () => $line->fresh()->update(['location_id' => $other->location_id]), 1452);
        $this->reject(fn () => $line->fresh()->update(['lot_id' => $other->lot_id]), 1452);
        $this->reject(fn () => $line->item->delete(), 1451);
        $this->assertSame($line->site_id, $line->location->site_id);
    }

    public function test_return_waste_preserves_each_fragment_and_normal_waste_retains_unique_buckets(): void
    {
        $first = SaleReturnLine::factory()->create(['disposition' => 'DESTROY', 'condition' => 'HOLD', 'waste_reason_id' => Reason::factory()->create(['type' => 'WASTE'])->id]);
        $group = SaleGroup::factory()->create(['sale_id' => $first->sale_id, 'group_no' => 2, 'product_id' => $first->product_id]);
        $item = SaleItem::factory()->create(['sale_group_id' => $group->id, 'lot_id' => $first->lot_id, 'line_no' => 2]);
        $second = SaleReturnLine::factory()->create(['sale_return_id' => $first->sale_return_id, 'sale_item_id' => $item->id,
            'line_no' => 2, 'disposition' => 'DESTROY', 'condition' => 'HOLD', 'waste_reason_id' => Reason::factory()->create(['type' => 'WASTE'])->id]);
        $return = $first->document;
        $waste = WasteDocument::factory()->create(['shift_id' => $return->shift_id, 'sale_return_id' => $return->id, 'sale_return_version' => 1, 'total_qty' => '2']);
        foreach ([$first, $second] as $index => $fragment) {
            WasteDocumentLine::factory()->create(['waste_document_id' => $waste->id, 'sale_return_line_id' => $fragment->id,
                'lot_id' => $fragment->lot_id, 'product_id' => $fragment->product_id, 'line_no' => $index + 1, 'condition' => 'HOLD',
                'before_qty' => (string) (2 - $index), 'after_qty' => (string) (1 - $index), 'reason_id' => $fragment->waste_reason_id]);
        }
        $this->assertSame(2, $waste->lines()->count());
        $this->assertSame([null, null], DB::table('waste_document_lines')->where('waste_document_id', $waste->id)->pluck('normal_lot_id')->all());
        $this->assertSame($return->id, $waste->saleReturn->id);
        $this->reject(fn () => WasteDocumentLine::factory()->create(['waste_document_id' => $waste->id, 'sale_return_line_id' => $first->id, 'lot_id' => $first->lot_id, 'line_no' => 3, 'condition' => 'HOLD']), 1062);
        $this->reject(fn () => $waste->update(['sale_return_version' => 2]), 3819);
        $normal = WasteDocumentLine::factory()->create();
        $this->reject(fn () => WasteDocumentLine::factory()->create(['waste_document_id' => $normal->waste_document_id, 'lot_id' => $normal->lot_id, 'line_no' => 2]), 1062);
        $this->reject(fn () => $waste->lines()->firstOrFail()->update(['lot_id' => Lot::factory()->create()->id]), 1452);
    }

    public function test_mysql_metadata_keeps_decimal_strings_uuid_datetime6_and_restrict_foreign_keys(): void
    {
        foreach (['sale_returns', 'sale_return_lines', 'sale_corrections', 'sale_correction_lines'] as $table) {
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
                    [$precision, $scale] = match ($column->COLUMN_NAME) {
                        'qty', 'affected_qty', 'total_qty', 'returned_qty_at_basis', 'eligible_qty', 'original_returned_qty_before', 'original_returned_qty_after', 'basis_consumed_before', 'basis_consumed_after' => [18, 3],
                        'new_unit_price' => [18, 4], 'exact_amount' => [38, 7], default => [20, 0],
                    };
                    $this->assertSame($precision, $column->NUMERIC_PRECISION);
                    $this->assertSame($scale, $column->NUMERIC_SCALE);
                }
            }
            $checks = DB::select("SELECT ENFORCED FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_TYPE = 'CHECK'", [$table]);
            $this->assertNotEmpty($checks);
            foreach ($checks as $check) {
                $this->assertSame('YES', $check->ENFORCED);
            }
            foreach (DB::select('SELECT DELETE_RULE, UPDATE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$table]) as $rule) {
                $this->assertSame('RESTRICT', $rule->DELETE_RULE);
                $this->assertSame('RESTRICT', $rule->UPDATE_RULE);
            }
        }
        $return = SaleReturn::factory()->create(['posted_at' => '2026-12-02 03:04:05.123456', 'total_original_amount' => '0', 'total_effective_amount' => '1', 'price_reversal_delta' => '-1']);
        $this->assertSame('123456', $return->fresh()->posted_at->format('u'));
        $this->assertSame('-1', $return->fresh()->price_reversal_delta);
    }

    private function reject(Closure $write, int $errno): void
    {
        try {
            $write();
            $this->fail('MySQL must reject an invalid B08 source.');
        } catch (QueryException $error) {
            $this->assertSame($errno, (int) ($error->errorInfo[1] ?? 0), $error->getMessage());
        }
    }
}
