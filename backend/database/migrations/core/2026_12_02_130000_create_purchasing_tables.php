<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\ColumnDefinition;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_plans', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            $table->string('code', 60)->charset('ascii')->collation('ascii_bin')->unique();
            $this->reference($table, 'supplier_id', 'suppliers');
            $this->reference($table, 'site_id', 'sites');
            $table->date('expected_date');
            $table->string('status', 20)->charset('ascii')->collation('ascii_bin')->default('DRAFT');
            $table->text('notes')->nullable();
            $table->unsignedInteger('version')->default(1);
            $this->reference($table, 'created_by', 'users');
            foreach (['sent', 'closed', 'cancelled'] as $action) {
                $this->reference($table, $action.'_by', 'users', true);
                $table->dateTime($action.'_at', 6)->nullable();
            }
            $table->string('close_reason', 1000)->nullable();
            $table->string('cancel_reason', 1000)->nullable();
            $table->dateTime('completed_at', 6)->nullable();
            $this->timestamps($table);
            $table->unique(['id', 'site_id'], 'purchase_plans_id_site_unique');
            $table->index(['site_id', 'status', 'expected_date', 'id'], 'purchase_plans_site_status_date_index');
            $table->index(['supplier_id', 'expected_date']);
        });
        DB::statement("ALTER TABLE purchase_plans ADD CONSTRAINT purchase_plans_status_check CHECK (status IN ('DRAFT','SENT','PARTIAL','RECEIVED','CLOSED_SHORT','CANCELLED')), ADD CONSTRAINT purchase_plans_version_check CHECK (version >= 1), ADD CONSTRAINT purchase_plans_sent_check CHECK ((sent_by IS NULL AND sent_at IS NULL AND status IN ('DRAFT','CANCELLED')) OR (sent_by IS NOT NULL AND sent_at IS NOT NULL AND status <> 'DRAFT')), ADD CONSTRAINT purchase_plans_closed_check CHECK ((status = 'CLOSED_SHORT' AND closed_by IS NOT NULL AND closed_at IS NOT NULL AND close_reason IS NOT NULL AND CHAR_LENGTH(TRIM(close_reason)) > 0) OR (status <> 'CLOSED_SHORT' AND closed_by IS NULL AND closed_at IS NULL AND close_reason IS NULL)), ADD CONSTRAINT purchase_plans_cancelled_check CHECK ((status = 'CANCELLED' AND cancelled_by IS NOT NULL AND cancelled_at IS NOT NULL AND cancel_reason IS NOT NULL AND CHAR_LENGTH(TRIM(cancel_reason)) > 0) OR (status <> 'CANCELLED' AND cancelled_by IS NULL AND cancelled_at IS NULL AND cancel_reason IS NULL)), ADD CONSTRAINT purchase_plans_completed_check CHECK ((status = 'RECEIVED' AND completed_at IS NOT NULL) OR (status <> 'RECEIVED' AND completed_at IS NULL))");

        Schema::create('purchase_plan_lines', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            $this->reference($table, 'purchase_plan_id', 'purchase_plans');
            $this->reference($table, 'product_id', 'products');
            $table->unsignedInteger('line_no');
            $table->date('expected_date');
            $table->decimal('planned_qty', 18, 3);
            $table->decimal('received_qty', 18, 3)->default('0.000');
            $table->decimal('optional_expected_cost', 18, 4)->nullable();
            $table->decimal('proposed_sale_price', 18, 4)->nullable();
            $table->text('notes')->nullable();
            $this->timestamps($table);
            $table->unique(['purchase_plan_id', 'product_id'], 'purchase_plan_lines_product_unique');
            $table->unique(['purchase_plan_id', 'line_no'], 'purchase_plan_lines_number_unique');
            $table->unique(['purchase_plan_id', 'id', 'product_id'], 'purchase_plan_lines_source_unique');
        });
        DB::statement('ALTER TABLE purchase_plan_lines ADD CONSTRAINT purchase_plan_lines_qty_check CHECK (line_no >= 1 AND planned_qty > 0 AND received_qty >= 0), ADD CONSTRAINT purchase_plan_lines_price_check CHECK ((optional_expected_cost IS NULL OR optional_expected_cost >= 0) AND (proposed_sale_price IS NULL OR proposed_sale_price >= 0))');

        Schema::create('goods_receipts', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            $table->string('code', 60)->charset('ascii')->collation('ascii_bin')->unique();
            $this->uuid($table, 'purchase_plan_id');
            $this->uuid($table, 'site_id');
            $this->uuid($table, 'shift_id');
            $this->uuid($table, 'business_period_id');
            $this->reference($table, 'received_by', 'users');
            $table->dateTime('received_at', 6);
            $table->dateTime('posted_at', 6);
            $table->string('status', 20)->charset('ascii')->collation('ascii_bin')->default('POSTED');
            $table->unsignedInteger('plan_version_before');
            $table->unsignedInteger('version')->default(1);
            $table->decimal('total_qty', 18, 3);
            $table->boolean('has_discrepancy')->default(false);
            $table->text('notes')->nullable();
            $this->timestamps($table);
            $table->foreign(['purchase_plan_id', 'site_id'], 'goods_receipts_plan_site_foreign')->references(['id', 'site_id'])->on('purchase_plans')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['site_id', 'shift_id', 'business_period_id'], 'goods_receipts_site_shift_period_foreign')->references(['site_id', 'id', 'business_period_id'])->on('shifts')->restrictOnDelete()->restrictOnUpdate();
            $table->unique(['id', 'purchase_plan_id'], 'goods_receipts_id_plan_unique');
            $table->index(['purchase_plan_id', 'posted_at', 'id'], 'goods_receipts_plan_posted_index');
            $table->index(['site_id', 'shift_id', 'posted_at']);
        });
        DB::statement("ALTER TABLE goods_receipts ADD CONSTRAINT goods_receipts_status_check CHECK (status = 'POSTED'), ADD CONSTRAINT goods_receipts_qty_check CHECK (total_qty > 0 AND plan_version_before >= 1 AND version >= 1)");

        Schema::create('goods_receipt_lines', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            $this->uuid($table, 'goods_receipt_id');
            $this->uuid($table, 'purchase_plan_id');
            $this->uuid($table, 'purchase_plan_line_id');
            $this->uuid($table, 'product_id');
            $table->unsignedInteger('line_no');
            $table->string('condition', 20)->charset('ascii')->collation('ascii_bin')->default('SELLABLE');
            $table->decimal('accepted_qty', 18, 3);
            $table->decimal('remaining_before_qty', 18, 3);
            $table->decimal('over_received_qty', 18, 3)->default('0.000');
            $table->string('discrepancy_note', 1000)->nullable();
            $this->timestamps($table);
            $table->foreign(['goods_receipt_id', 'purchase_plan_id'], 'goods_receipt_lines_receipt_plan_foreign')->references(['id', 'purchase_plan_id'])->on('goods_receipts')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['purchase_plan_id', 'purchase_plan_line_id', 'product_id'], 'goods_receipt_lines_plan_product_foreign')->references(['purchase_plan_id', 'id', 'product_id'])->on('purchase_plan_lines')->restrictOnDelete()->restrictOnUpdate();
            $table->unique(['goods_receipt_id', 'purchase_plan_line_id'], 'goods_receipt_lines_plan_line_unique');
            $table->unique(['goods_receipt_id', 'line_no'], 'goods_receipt_lines_number_unique');
            $table->unique(['id', 'product_id'], 'goods_receipt_lines_id_product_unique');
        });
        DB::statement("ALTER TABLE goods_receipt_lines ADD CONSTRAINT goods_receipt_lines_qty_check CHECK (line_no >= 1 AND accepted_qty > 0 AND remaining_before_qty >= 0 AND over_received_qty >= 0 AND over_received_qty = GREATEST(accepted_qty - remaining_before_qty, 0)), ADD CONSTRAINT goods_receipt_lines_condition_check CHECK (`condition` IN ('SELLABLE','HOLD')), ADD CONSTRAINT goods_receipt_lines_overage_check CHECK (over_received_qty = 0 OR (discrepancy_note IS NOT NULL AND CHAR_LENGTH(TRIM(discrepancy_note)) > 0))");

        Schema::create('goods_receipt_attachments', function (Blueprint $table): void {
            $this->reference($table, 'goods_receipt_id', 'goods_receipts');
            $this->reference($table, 'attachment_id', 'attachments');
            $table->primary(['goods_receipt_id', 'attachment_id']);
            $table->unique('attachment_id');
            $table->dateTime('created_at', 6)->nullable();
        });
        Schema::create('lot_sale_price_suggestions', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            $this->reference($table, 'lot_id', 'lots');
            $this->reference($table, 'site_id', 'sites');
            $table->decimal('suggested_price', 18, 4);
            $table->unsignedInteger('version')->default(1);
            $table->dateTime('effective_at', 6);
            $this->reference($table, 'changed_by', 'users');
            $this->timestamps($table);
            $table->unique(['lot_id', 'site_id', 'version'], 'lot_sale_price_suggestions_version_unique');
            $table->index(['lot_id', 'site_id', 'effective_at'], 'lot_sale_price_suggestions_effective_index');
        });
        DB::statement('ALTER TABLE lot_sale_price_suggestions ADD CONSTRAINT lot_sale_price_suggestions_value_check CHECK (suggested_price >= 0 AND version >= 1)');
        Schema::table('lots', function (Blueprint $table): void {
            $table->unique('origin_receipt_line_id', 'lots_receipt_line_unique');
            $table->foreign(['origin_receipt_line_id', 'product_id'], 'lots_receipt_line_product_foreign')->references(['id', 'product_id'])->on('goods_receipt_lines')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::table('lots', function (Blueprint $table): void {
            $table->dropForeign('lots_receipt_line_product_foreign');
            $table->dropUnique('lots_receipt_line_unique');
        });
        foreach (['lot_sale_price_suggestions', 'goods_receipt_attachments', 'goods_receipt_lines', 'goods_receipts', 'purchase_plan_lines', 'purchase_plans'] as $name) {
            Schema::dropIfExists($name);
        }
    }

    private function uuid(Blueprint $table, string $column): ColumnDefinition
    {
        return $table->char($column, 36)->charset('ascii')->collation('ascii_bin');
    }

    private function reference(Blueprint $table, string $column, string $parent, bool $nullable = false): void
    {
        $field = $this->uuid($table, $column);
        if ($nullable) {
            $field->nullable();
        }
        $table->foreign($column)->references('id')->on($parent)->restrictOnDelete()->restrictOnUpdate();
    }

    private function timestamps(Blueprint $table): void
    {
        $table->dateTime('created_at', 6)->nullable();
        $table->dateTime('updated_at', 6)->nullable();
    }
};
