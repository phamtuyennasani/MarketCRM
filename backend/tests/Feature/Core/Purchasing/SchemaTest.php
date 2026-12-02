<?php

namespace Tests\Feature\Core\Purchasing;

use App\Models\Attachment;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\Lot;
use App\Models\LotSalePriceSuggestion;
use App\Models\Product;
use App\Models\PurchasePlan;
use App\Models\PurchasePlanLine;
use App\Models\Site;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SchemaTest extends TestCase
{
    public function test_draft_plans_do_not_create_stock_and_lines_preserve_unknown_cost_separately_from_zero(): void
    {
        $plan = PurchasePlan::factory()->create();
        $unknown = PurchasePlanLine::factory()->create(['purchase_plan_id' => $plan->id]);
        $zero = PurchasePlanLine::factory()->create(['purchase_plan_id' => $plan->id, 'line_no' => 2, 'optional_expected_cost' => '0', 'proposed_sale_price' => '0']);
        $this->assertNull($unknown->optional_expected_cost);
        $this->assertSame('0.0000', $zero->optional_expected_cost);
        $this->assertSame('0.0000', $zero->proposed_sale_price);
        $this->assertSame('0.000', $unknown->received_qty);
        $this->assertSame(2, $plan->lines()->count());
        foreach (['lots', 'goods_receipts', 'stock_events', 'stock_movements', 'stock_balances'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->reject(fn () => $unknown->update(['planned_qty' => '0']), 3819);
        $this->reject(fn () => $unknown->fresh()->update(['received_qty' => '-0.001']), 3819);
        $this->reject(fn () => $unknown->fresh()->update(['optional_expected_cost' => '-0.0001']), 3819);
        $this->reject(fn () => PurchasePlanLine::factory()->create(['purchase_plan_id' => $plan->id, 'product_id' => $unknown->product_id, 'line_no' => 3]), 1062);
    }

    public function test_plan_status_requires_coherent_actor_time_and_reason_metadata(): void
    {
        $plan = PurchasePlan::factory()->create();
        $this->reject(fn () => $plan->update(['status' => 'SENT']), 3819);
        $sent = PurchasePlan::factory()->sent()->create();
        $this->reject(fn () => $sent->update(['status' => 'CLOSED_SHORT']), 3819);
        $this->reject(fn () => $sent->fresh()->update(['status' => 'CANCELLED']), 3819);
        $this->reject(fn () => $sent->fresh()->update(['status' => 'RECEIVED']), 3819);
        $this->reject(fn () => $sent->fresh()->update(['version' => 0]), 3819);
        $sent->refresh()->update(['status' => 'CLOSED_SHORT', 'closed_by' => $sent->created_by, 'closed_at' => '2026-12-02 10:00:00.123456', 'close_reason' => 'Nhà cung cấp không giao phần còn lại.']);
        $this->assertSame('123456', $sent->fresh()->closed_at->format('u'));
    }

    public function test_receipt_must_use_the_plans_site_and_the_sites_actual_shift_and_period(): void
    {
        $receipt = GoodsReceipt::factory()->create();
        $this->assertSame($receipt->site_id, $receipt->plan->site_id);
        $this->assertSame($receipt->site_id, $receipt->shift->site_id);
        $this->assertSame($receipt->business_period_id, $receipt->shift->business_period_id);
        $this->reject(fn () => $receipt->update(['site_id' => Site::factory()->create()->id]), 1452);
        $this->reject(fn () => $receipt->fresh()->update(['business_period_id' => (string) Str::uuid()]), 1452);
        $this->reject(fn () => $receipt->fresh()->update(['total_qty' => '0']), 3819);
        $this->reject(fn () => $receipt->fresh()->update(['status' => 'DRAFT']), 3819);
    }

    public function test_receipt_line_cannot_belong_to_another_plan_or_product_and_each_product_is_received_once_per_receipt(): void
    {
        $line = GoodsReceiptLine::factory()->create();
        $other = PurchasePlanLine::factory()->create();
        $this->assertSame($line->purchase_plan_id, $line->receipt->purchase_plan_id);
        $this->assertSame($line->product_id, $line->planLine->product_id);
        $this->reject(fn () => $line->update(['purchase_plan_line_id' => $other->id]), 1452);
        $this->reject(fn () => $line->fresh()->update(['product_id' => Product::factory()->create()->id]), 1452);
        $line->refresh();
        $this->reject(fn () => GoodsReceiptLine::factory()->create(['goods_receipt_id' => $line->goods_receipt_id, 'purchase_plan_id' => $line->purchase_plan_id, 'purchase_plan_line_id' => $line->purchase_plan_line_id, 'product_id' => $line->product_id, 'line_no' => 2]), 1062);
        $this->reject(fn () => $line->receipt->delete(), 1451);
    }

    public function test_received_overage_is_exact_and_requires_a_nonempty_reason(): void
    {
        $line = GoodsReceiptLine::factory()->create();
        $this->reject(fn () => $line->update(['accepted_qty' => '101.000']), 3819);
        $this->reject(fn () => $line->fresh()->update(['accepted_qty' => '101.000', 'over_received_qty' => '1.000']), 3819);
        $this->reject(fn () => $line->fresh()->update(['accepted_qty' => '101.000', 'over_received_qty' => '1.000', 'discrepancy_note' => '   ']), 3819);
        $line->refresh()->update(['accepted_qty' => '100.001', 'over_received_qty' => '0.001', 'discrepancy_note' => 'Cân thực tế có phần thừa.']);
        $this->assertSame('0.001', $line->fresh()->over_received_qty);
        $this->assertSame('100.001', $line->fresh()->accepted_qty);
        $this->reject(fn () => $line->fresh()->update(['accepted_qty' => '0']), 3819);
    }

    public function test_a_receipt_line_has_one_lot_of_the_same_product_and_cannot_be_deleted_after_linkage(): void
    {
        $line = GoodsReceiptLine::factory()->create();
        $lot = Lot::factory()->create(['origin_type' => 'SUPPLIER_RECEIPT', 'opening_balance_id' => null, 'origin_receipt_line_id' => $line->id, 'product_id' => $line->product_id]);
        $this->assertSame($line->id, $lot->originReceiptLine->id);
        $this->assertSame($lot->id, $line->lot->id);
        $this->reject(fn () => Lot::factory()->create(['origin_type' => 'SUPPLIER_RECEIPT', 'opening_balance_id' => null, 'origin_receipt_line_id' => $line->id, 'product_id' => $line->product_id]), 1062);
        $this->reject(fn () => $lot->update(['product_id' => Product::factory()->create()->id]), 1452);
        $this->reject(fn () => $line->delete(), 1451);
        $this->reject(fn () => $lot->fresh()->update(['origin_receipt_line_id' => (string) Str::uuid()]), 1452);
    }

    public function test_optional_attachments_and_suggested_sale_prices_keep_source_history(): void
    {
        $receipt = GoodsReceipt::factory()->create();
        $this->assertCount(0, $receipt->attachments);
        $attachment = Attachment::factory()->create();
        $receipt->attachments()->attach($attachment, ['created_at' => '2026-12-02 10:00:00.123456']);
        $this->assertSame($attachment->id, $receipt->attachments()->sole()->id);
        $other = GoodsReceipt::factory()->create();
        $this->reject(fn () => $other->attachments()->attach($attachment), 1062);
        $this->reject(fn () => $attachment->delete(), 1451);
        $price = LotSalePriceSuggestion::factory()->create(['suggested_price' => '0.0000']);
        $this->assertSame('0.0000', $price->suggested_price);
        $this->reject(fn () => $price->update(['suggested_price' => '-0.0001']), 3819);
        $this->reject(fn () => LotSalePriceSuggestion::factory()->create(['lot_id' => $price->lot_id, 'site_id' => $price->site_id, 'version' => 1]), 1062);
        LotSalePriceSuggestion::factory()->create(['lot_id' => $price->lot_id, 'site_id' => $price->site_id, 'version' => 2]);
        $this->assertSame(2, $price->lot->salePriceSuggestions()->count());
    }

    public function test_mysql_schema_uses_uuid_exact_decimals_datetime6_enforced_checks_and_restrict_foreign_keys(): void
    {
        $tables = ['purchase_plans', 'purchase_plan_lines', 'goods_receipts', 'goods_receipt_lines', 'goods_receipt_attachments', 'lot_sale_price_suggestions'];
        foreach ($tables as $table) {
            foreach (DB::select('SELECT COLUMN_NAME, DATA_TYPE, CHARACTER_MAXIMUM_LENGTH, COLLATION_NAME, DATETIME_PRECISION FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$table]) as $column) {
                if ($column->COLUMN_NAME === 'id' || str_ends_with($column->COLUMN_NAME, '_id') || str_ends_with($column->COLUMN_NAME, '_by')) {
                    $this->assertSame('char', $column->DATA_TYPE);
                    $this->assertSame(36, $column->CHARACTER_MAXIMUM_LENGTH);
                    $this->assertSame('ascii_bin', $column->COLLATION_NAME);
                }
                if (str_ends_with($column->COLUMN_NAME, '_at')) {
                    $this->assertSame('datetime', $column->DATA_TYPE);
                    $this->assertSame(6, $column->DATETIME_PRECISION);
                }
            }
            foreach (DB::select('SELECT DELETE_RULE, UPDATE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$table]) as $rule) {
                $this->assertSame('RESTRICT', $rule->DELETE_RULE);
                $this->assertSame('RESTRICT', $rule->UPDATE_RULE);
            }
            foreach (DB::select("SELECT ENFORCED FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_TYPE = 'CHECK'", [$table]) as $check) {
                $this->assertSame('YES', $check->ENFORCED);
            }
        }
        $column = DB::selectOne("SELECT NUMERIC_PRECISION, NUMERIC_SCALE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'goods_receipt_lines' AND COLUMN_NAME = 'accepted_qty'");
        $this->assertSame(18, $column->NUMERIC_PRECISION);
        $this->assertSame(3, $column->NUMERIC_SCALE);
    }

    private function reject(Closure $write, int $errno): void
    {
        try {
            $write();
            $this->fail('MySQL must reject an invalid purchasing record.');
        } catch (QueryException $exception) {
            $this->assertSame($errno, (int) ($exception->errorInfo[1] ?? 0), $exception->getMessage());
        }
    }
}
