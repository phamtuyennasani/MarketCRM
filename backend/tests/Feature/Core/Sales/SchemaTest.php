<?php

namespace Tests\Feature\Core\Sales;

use App\Models\Lot;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleGroup;
use App\Models\SaleItem;
use App\Models\Shift;
use App\Models\Site;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SchemaTest extends TestCase
{
    public function test_retail_allows_no_customer_and_zero_price_but_wholesale_requires_a_real_customer(): void
    {
        $retail = Sale::factory()->create(['total_amount' => '0']);
        $this->assertNull($retail->customer_id);
        $this->assertSame('0', $retail->fresh()->total_amount);
        $this->reject(fn () => $retail->update(['sale_kind' => 'WHOLESALE']), 3819);
        $this->reject(fn () => $retail->fresh()->update(['sale_kind' => 'OTHER']), 3819);
        $this->reject(fn () => $retail->fresh()->update(['customer_id' => (string) Str::uuid()]), 1452);
        $wholesale = Sale::factory()->wholesale()->create();
        $this->assertSame('WHOLESALE', $wholesale->customer->type);
        $this->reject(fn () => DB::table('customers')->where('id', $wholesale->customer_id)->delete(), 1451);
        $this->reject(fn () => $wholesale->update(['customer_id' => null]), 3819);
    }

    public function test_sale_site_shift_and_business_period_are_one_actual_composite_scope(): void
    {
        $sale = Sale::factory()->create();
        $this->assertSame($sale->site_id, $sale->shift->site_id);
        $this->assertSame($sale->business_period_id, $sale->shift->business_period_id);
        $other = Shift::factory()->create();
        $this->reject(fn () => $sale->update(['site_id' => $other->site_id]), 1452);
        $this->reject(fn () => $sale->fresh()->update(['shift_id' => $other->id]), 1452);
        $this->reject(fn () => $sale->fresh()->update(['business_period_id' => $other->business_period_id]), 1452);
        $this->reject(fn () => $sale->fresh()->update(['site_id' => Site::factory()->create()->id]), 1452);
        $this->reject(fn () => $sale->shift->delete(), 1451);
    }

    public function test_posted_sale_header_rejects_invalid_totals_states_versions_keys_and_duplicate_codes(): void
    {
        $sale = Sale::factory()->create();
        foreach ([['status' => 'DRAFT'], ['total_qty' => '0'], ['total_amount' => '-1'], ['version' => 0], ['preview_fingerprint' => 'invalid'], ['preview_fingerprint' => str_repeat('g', 64)]] as $values) {
            $this->reject(fn () => $sale->fresh()->update($values), 3819);
        }
        $this->reject(fn () => Sale::factory()->create(['shift_id' => $sale->shift_id, 'code' => $sale->code]), 1062);
        $this->assertSame('POSTED', $sale->fresh()->status);
        $this->assertSame(1, $sale->fresh()->version);
    }

    public function test_same_product_may_have_two_price_groups_but_group_numbers_and_confirmed_money_are_enforced(): void
    {
        $sale = Sale::factory()->create(['total_qty' => '2', 'total_amount' => '35000']);
        $first = SaleGroup::factory()->create(['sale_id' => $sale->id]);
        $second = SaleGroup::factory()->create(['sale_id' => $sale->id, 'group_no' => 2, 'product_id' => $first->product_id, 'unit_price' => '20000', 'confirmed_amount' => '20000']);
        $this->assertSame($first->product_id, $second->product_id);
        $this->assertSame('35000', $sale->groups()->sum('confirmed_amount'));
        $this->assertSame(2, $sale->groups()->count());
        $this->reject(fn () => SaleGroup::factory()->create(['sale_id' => $sale->id, 'group_no' => 2]), 1062);
        foreach ([['group_no' => 0], ['total_qty' => '0'], ['unit_price' => '-0.0001'], ['confirmed_amount' => '14999'], ['rounding_rule' => 'EACH_LINE_HALF_UP']] as $values) {
            $this->reject(fn () => $first->fresh()->update($values), 3819);
        }
        $this->reject(fn () => DB::table('products')->where('id', $first->product_id)->delete(), 1451);
    }

    public function test_items_cannot_cross_sale_group_product_or_lot_product_and_references_are_restricted(): void
    {
        $item = SaleItem::factory()->create();
        $other = SaleGroup::factory()->create();
        $this->assertSame($item->sale_id, $item->group->sale_id);
        $this->assertSame($item->product_id, $item->lot->product_id);
        $this->reject(fn () => $item->update(['sale_group_id' => $other->id]), 1452);
        $this->reject(fn () => $item->fresh()->update(['product_id' => Product::factory()->create()->id]), 1452);
        $otherLot = Lot::factory()->create();
        $this->reject(fn () => $item->fresh()->update(['lot_id' => $otherLot->id]), 1452);
        $this->reject(fn () => $item->group->delete(), 1451);
        $this->reject(fn () => $item->sale->delete(), 1451);
        $this->reject(fn () => $item->lot->delete(), 1451);
    }

    public function test_fractional_exact_amount_and_residual_allocation_round_trip_and_sum_to_group(): void
    {
        $sale = Sale::factory()->create(['total_qty' => '3.030', 'total_amount' => '37875', 'posted_at' => '2026-12-02 18:00:00.123456']);
        $group = SaleGroup::factory()->create(['sale_id' => $sale->id, 'total_qty' => '3.030', 'unit_price' => '12500', 'confirmed_amount' => '37875']);
        $first = SaleItem::factory()->create(['sale_group_id' => $group->id, 'qty' => '1.015', 'unit_price' => '12500', 'exact_amount' => '12687.5000000', 'line_amount' => '12688', 'rounding_allocation' => '1']);
        $second = SaleItem::factory()->create(['sale_group_id' => $group->id, 'line_no' => 2, 'qty' => '2.015', 'unit_price' => '12500', 'exact_amount' => '25187.5000000', 'line_amount' => '25187', 'rounding_allocation' => '0']);
        $this->assertSame('12687.5000000', $first->fresh()->exact_amount);
        $this->assertSame('25187.5000000', $second->fresh()->exact_amount);
        $this->assertSame('1', $first->fresh()->rounding_allocation);
        $this->assertSame('37875', $group->items()->sum('line_amount'));
        $this->assertSame('3.030', $group->items()->sum('qty'));
        $this->assertSame('123456', $sale->fresh()->posted_at->format('u'));
        foreach ([['qty' => '0'], ['exact_amount' => '12687.5000001'], ['line_amount' => '12687'], ['rounding_allocation' => '2'], ['line_no' => 0]] as $values) {
            $this->reject(fn () => $first->fresh()->update($values), 3819);
        }
        $this->reject(fn () => SaleItem::factory()->create(['sale_group_id' => $group->id, 'line_no' => 2]), 1062);
        $this->reject(fn () => SaleItem::factory()->create(['sale_group_id' => $group->id, 'line_no' => 3, 'lot_id' => $first->lot_id]), 1062);
    }

    public function test_sale_global_line_numbers_are_unique_even_between_different_product_groups(): void
    {
        $item = SaleItem::factory()->create();
        $otherGroup = SaleGroup::factory()->create(['sale_id' => $item->sale_id, 'group_no' => 2]);
        $this->reject(fn () => SaleItem::factory()->create(['sale_group_id' => $otherGroup->id, 'line_no' => 1]), 1062);
        $second = SaleItem::factory()->create(['sale_group_id' => $otherGroup->id, 'line_no' => 2]);
        $this->assertSame($item->sale_id, $second->sale_id);
        $this->assertSame(2, $item->sale->items()->count());
    }

    public function test_mysql_metadata_enforces_exact_decimals_uuid_datetime6_checks_and_restrict_foreign_keys(): void
    {
        foreach (['sales', 'sale_groups', 'sale_items'] as $table) {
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
                        'qty', 'total_qty' => [18, 3], 'unit_price' => [18, 4], 'exact_amount' => [38, 7], default => [20, 0],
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
    }

    private function reject(Closure $write, int $errno): void
    {
        try {
            $write();
            $this->fail('MySQL must reject an invalid Sales record.');
        } catch (QueryException $error) {
            $this->assertSame($errno, (int) ($error->errorInfo[1] ?? 0), $error->getMessage());
        }
    }
}
