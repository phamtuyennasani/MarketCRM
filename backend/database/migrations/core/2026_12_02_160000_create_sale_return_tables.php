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
        Schema::table('sale_items', function (Blueprint $table): void {
            $table->unique(['id', 'sale_id', 'lot_id', 'product_id'], 'sale_items_return_identity_unique');
            $table->unique(['id', 'sale_id', 'sale_group_id', 'lot_id', 'product_id'], 'sale_items_correction_identity_unique');
        });
        Schema::create('sale_corrections', function (Blueprint $table): void {
            $this->header($table, 'corrections');
            $table->string('type', 5)->charset('ascii')->collation('ascii_bin');
            $this->uuid($table, 'approved_by')->nullable();
            $table->foreign('approved_by')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
            $table->dateTime('approved_at', 6)->nullable();
            $table->json('groups_snapshot');
            $table->boolean('confirmed_not_delivered')->nullable();
            $table->decimal('affected_qty', 18, 3);
            $table->decimal('total_revenue_delta', 20, 0);
            foreach (['base_void_amount', 'effective_void_amount', 'linked_void_delta'] as $column) {
                $table->decimal($column, 20, 0)->nullable();
            }
            $this->uuid($table, 'void_sale_id')->nullable()->storedAs("CASE WHEN type = 'VOID' THEN sale_id ELSE NULL END");
            $table->unique('void_sale_id', 'corrections_one_void_per_sale_unique');
            $table->unique(['id', 'sale_id', 'type'], 'corrections_sale_type_unique');
        });
        DB::statement("ALTER TABLE sale_corrections ADD CONSTRAINT corrections_status_check CHECK (status = 'POSTED' AND version = 1), ADD CONSTRAINT corrections_values_check CHECK (affected_qty > 0 AND ((type = 'PRICE' AND approved_by IS NOT NULL AND approved_at IS NOT NULL AND confirmed_not_delivered IS NULL AND base_void_amount IS NULL AND effective_void_amount IS NULL AND linked_void_delta IS NULL) OR (type = 'VOID' AND approved_by IS NULL AND approved_at IS NULL AND confirmed_not_delivered = 1 AND confirmed_not_delivered IS NOT NULL AND base_void_amount IS NOT NULL AND effective_void_amount IS NOT NULL AND linked_void_delta IS NOT NULL AND base_void_amount >= 0 AND effective_void_amount >= 0 AND linked_void_delta = base_void_amount - effective_void_amount AND total_revenue_delta = -effective_void_amount)))");
        Schema::create('sale_correction_lines', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            foreach (['sale_correction_id', 'sale_id', 'sale_group_id', 'sale_item_id', 'lot_id', 'product_id'] as $column) {
                $this->uuid($table, $column);
            }
            $table->string('correction_type', 5)->charset('ascii')->collation('ascii_bin');
            $table->unsignedInteger('line_no');
            $table->unsignedInteger('basis_version')->nullable();
            $this->uuid($table, 'previous_basis_id')->nullable();
            foreach (['returned_qty_at_basis', 'eligible_qty', 'qty'] as $column) {
                $table->decimal($column, 18, 3)->nullable();
            }
            foreach (['original_returned_amount_at_basis', 'effective_remaining_before', 'target_remaining_amount', 'amount_delta', 'rounding_allocation', 'allocated_original_amount', 'effective_void_amount', 'linked_void_delta'] as $column) {
                $table->decimal($column, 20, 0)->nullable();
            }
            $table->decimal('new_unit_price', 18, 4)->nullable();
            $table->decimal('exact_amount', 38, 7)->nullable();
            $this->uuid($table, 'price_basis_id')->nullable();
            $this->basisType($table);
            $this->timestamps($table);
            $table->unique(['sale_correction_id', 'line_no'], 'correction_lines_number_unique');
            $table->unique(['sale_correction_id', 'sale_item_id'], 'correction_lines_item_unique');
            $table->unique(['sale_item_id', 'basis_version'], 'correction_lines_basis_version_unique');
            $table->unique(['id', 'sale_item_id', 'correction_type'], 'correction_lines_basis_identity_unique');
            $table->foreign(['sale_correction_id', 'sale_id', 'correction_type'], 'correction_lines_parent_type_foreign')->references(['id', 'sale_id', 'type'])->on('sale_corrections')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['sale_item_id', 'sale_id', 'sale_group_id', 'lot_id', 'product_id'], 'correction_lines_item_identity_foreign')->references(['id', 'sale_id', 'sale_group_id', 'lot_id', 'product_id'])->on('sale_items')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['previous_basis_id', 'sale_item_id', 'correction_type'], 'correction_lines_previous_basis_foreign')->references(['id', 'sale_item_id', 'correction_type'])->on('sale_correction_lines')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['price_basis_id', 'sale_item_id', 'price_basis_type'], 'correction_lines_void_basis_foreign')->references(['id', 'sale_item_id', 'correction_type'])->on('sale_correction_lines')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement("ALTER TABLE sale_correction_lines ADD CONSTRAINT correction_lines_values_check CHECK (line_no >= 1 AND ((correction_type = 'PRICE' AND basis_version IS NOT NULL AND basis_version >= 1 AND returned_qty_at_basis IS NOT NULL AND returned_qty_at_basis >= 0 AND eligible_qty IS NOT NULL AND eligible_qty > 0 AND original_returned_amount_at_basis IS NOT NULL AND original_returned_amount_at_basis >= 0 AND effective_remaining_before IS NOT NULL AND effective_remaining_before >= 0 AND target_remaining_amount IS NOT NULL AND target_remaining_amount >= 0 AND amount_delta IS NOT NULL AND amount_delta = target_remaining_amount - effective_remaining_before AND new_unit_price IS NOT NULL AND new_unit_price >= 0 AND exact_amount IS NOT NULL AND exact_amount = eligible_qty * new_unit_price AND rounding_allocation IS NOT NULL AND rounding_allocation IN (0,1) AND target_remaining_amount = FLOOR(exact_amount) + rounding_allocation AND qty IS NULL AND allocated_original_amount IS NULL AND effective_void_amount IS NULL AND linked_void_delta IS NULL AND price_basis_id IS NULL) OR (correction_type = 'VOID' AND basis_version IS NULL AND previous_basis_id IS NULL AND returned_qty_at_basis IS NULL AND eligible_qty IS NULL AND original_returned_amount_at_basis IS NULL AND effective_remaining_before IS NULL AND target_remaining_amount IS NULL AND amount_delta IS NULL AND new_unit_price IS NULL AND exact_amount IS NULL AND rounding_allocation IS NULL AND qty IS NOT NULL AND qty > 0 AND allocated_original_amount IS NOT NULL AND allocated_original_amount >= 0 AND effective_void_amount IS NOT NULL AND effective_void_amount >= 0 AND linked_void_delta IS NOT NULL AND linked_void_delta = allocated_original_amount - effective_void_amount)))");
        Schema::create('sale_returns', function (Blueprint $table): void {
            $this->header($table, 'returns');
            $table->json('attachment_ids');
            $table->decimal('total_qty', 18, 3);
            foreach (['total_original_amount', 'total_effective_amount', 'price_reversal_delta'] as $column) {
                $table->decimal($column, 20, 0);
            }
            $table->string('financial_status', 24)->charset('ascii')->collation('ascii_bin')->default('PENDING_REVIEW');
            $table->unique(['id', 'sale_id', 'site_id'], 'returns_parent_scope_unique');
            $table->unique(['id', 'site_id', 'shift_id', 'business_period_id', 'version'], 'returns_waste_scope_unique');
        });
        DB::statement("ALTER TABLE sale_returns ADD CONSTRAINT returns_values_check CHECK (status IN ('POSTING','POSTED') AND version = 1 AND total_qty > 0 AND total_original_amount >= 0 AND total_effective_amount >= 0 AND price_reversal_delta = total_original_amount - total_effective_amount AND financial_status = 'PENDING_REVIEW')");
        Schema::create('sale_return_lines', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            foreach (['sale_return_id', 'sale_id', 'site_id', 'sale_item_id', 'lot_id', 'product_id', 'location_id'] as $column) {
                $this->uuid($table, $column);
            }
            $table->unsignedInteger('line_no');
            $table->string('disposition', 16)->charset('ascii')->collation('ascii_bin');
            $table->string('condition', 16)->charset('ascii')->collation('ascii_bin');
            foreach (['qty', 'original_returned_qty_before', 'original_returned_qty_after', 'basis_consumed_before', 'basis_consumed_after'] as $column) {
                $table->decimal($column, 18, 3);
            }
            $this->uuid($table, 'price_basis_id')->nullable();
            $this->basisType($table);
            foreach (['allocated_return_amount', 'effective_return_amount', 'linked_revenue_delta'] as $column) {
                $table->decimal($column, 20, 0);
            }
            $this->uuid($table, 'waste_reason_id')->nullable();
            $table->foreign('waste_reason_id')->references('id')->on('reasons')->restrictOnDelete()->restrictOnUpdate();
            $table->text('notes')->nullable();
            $this->timestamps($table);
            $table->unique(['sale_return_id', 'line_no'], 'return_lines_number_unique');
            $table->unique(['sale_return_id', 'sale_item_id', 'disposition'], 'return_lines_item_disposition_unique');
            $table->unique(['id', 'lot_id', 'product_id'], 'return_lines_waste_identity_unique');
            $table->foreign(['sale_return_id', 'sale_id', 'site_id'], 'return_lines_parent_scope_foreign')->references(['id', 'sale_id', 'site_id'])->on('sale_returns')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['site_id', 'location_id'], 'return_lines_location_foreign')->references(['site_id', 'id'])->on('stock_locations')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['sale_item_id', 'sale_id', 'lot_id', 'product_id'], 'return_lines_item_identity_foreign')->references(['id', 'sale_id', 'lot_id', 'product_id'])->on('sale_items')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['price_basis_id', 'sale_item_id', 'price_basis_type'], 'return_lines_price_basis_foreign')->references(['id', 'sale_item_id', 'correction_type'])->on('sale_correction_lines')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement("ALTER TABLE sale_return_lines ADD CONSTRAINT return_lines_values_check CHECK (line_no >= 1 AND qty > 0 AND original_returned_qty_before >= 0 AND original_returned_qty_after = original_returned_qty_before + qty AND basis_consumed_before >= 0 AND basis_consumed_after = basis_consumed_before + qty AND allocated_return_amount >= 0 AND effective_return_amount >= 0 AND linked_revenue_delta = allocated_return_amount - effective_return_amount), ADD CONSTRAINT return_lines_disposition_check CHECK ((disposition = 'SELLABLE' AND `condition` = 'SELLABLE' AND waste_reason_id IS NULL) OR (disposition = 'HOLD' AND `condition` = 'HOLD' AND waste_reason_id IS NULL) OR (disposition = 'DESTROY' AND `condition` = 'HOLD' AND waste_reason_id IS NOT NULL))");
        foreach (['sale_corrections', 'sale_returns'] as $name) {
            DB::statement("ALTER TABLE {$name} ADD CONSTRAINT {$name}_source_check CHECK (CHAR_LENGTH(TRIM(reason)) > 0 AND source_fingerprint REGEXP '^[0-9a-f]{64}$')");
        }
        Schema::table('waste_documents', function (Blueprint $table): void {
            $this->uuid($table, 'sale_return_id')->nullable()->unique();
            $table->unsignedInteger('sale_return_version')->nullable();
            $table->foreign(['sale_return_id', 'site_id', 'shift_id', 'business_period_id', 'sale_return_version'], 'waste_documents_return_scope_foreign')->references(['id', 'site_id', 'shift_id', 'business_period_id', 'version'])->on('sale_returns')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE waste_documents ADD CONSTRAINT waste_documents_return_check CHECK (((sale_return_id IS NULL AND sale_return_version IS NULL) OR (sale_return_id IS NOT NULL AND sale_return_version = 1 AND sale_return_version IS NOT NULL)) AND (sale_return_id IS NULL OR stock_count_id IS NULL))');
        Schema::table('waste_document_lines', function (Blueprint $table): void {
            $this->uuid($table, 'sale_return_line_id')->nullable()->unique();
            $table->foreign(['sale_return_line_id', 'lot_id', 'product_id'], 'waste_lines_return_identity_foreign')->references(['id', 'lot_id', 'product_id'])->on('sale_return_lines')->restrictOnDelete()->restrictOnUpdate();
            $this->uuid($table, 'normal_lot_id')->nullable()->storedAs('CASE WHEN sale_return_line_id IS NULL THEN lot_id ELSE NULL END');
            $table->dropUnique('waste_lines_lot_condition_unique');
            $table->unique(['waste_document_id', 'normal_lot_id', 'condition'], 'waste_lines_normal_bucket_unique');
        });
        DB::statement("ALTER TABLE waste_document_lines ADD CONSTRAINT waste_lines_return_check CHECK (sale_return_line_id IS NULL OR (stock_count_line_id IS NULL AND `condition` = 'HOLD'))");
        DB::statement('ALTER TABLE attachments DROP CHECK attachments_bound_source_check');
        DB::statement("ALTER TABLE attachments ADD CONSTRAINT attachments_bound_source_check CHECK ((bound_source_type IS NULL AND bound_source_id IS NULL) OR (bound_source_type IS NOT NULL AND bound_source_id IS NOT NULL AND bound_source_type IN ('WASTE_DOCUMENT','STOCK_COUNT','STOCK_CONDITION_CHANGE','SALE_RETURN')))");
    }

    public function down(): void
    {
        // Rolling back drops B08 documents. Remove only their derived waste rows;
        // normal/count waste must survive the downgrade with its old bucket key.
        $returnWasteIds = DB::table('waste_documents')->whereNotNull('sale_return_id')->pluck('id');
        DB::table('waste_document_lines')->whereNotNull('sale_return_line_id')->orWhereIn('waste_document_id', $returnWasteIds)->delete();
        DB::table('waste_documents')->whereIn('id', $returnWasteIds)->delete();
        // Keep uploaded evidence and files; only the soon-to-be-dropped binding ends.
        DB::table('attachments')->where('bound_source_type', 'SALE_RETURN')->update(['bound_source_type' => null, 'bound_source_id' => null]);
        DB::statement('ALTER TABLE attachments DROP CHECK attachments_bound_source_check');
        DB::statement("ALTER TABLE attachments ADD CONSTRAINT attachments_bound_source_check CHECK ((bound_source_type IS NULL AND bound_source_id IS NULL) OR (bound_source_type IS NOT NULL AND bound_source_id IS NOT NULL AND bound_source_type IN ('WASTE_DOCUMENT','STOCK_COUNT','STOCK_CONDITION_CHANGE')))");
        DB::statement('ALTER TABLE waste_document_lines DROP CHECK waste_lines_return_check');
        Schema::table('waste_document_lines', function (Blueprint $table): void {
            $table->dropForeign('waste_lines_return_identity_foreign');
            $table->dropIndex('waste_lines_return_identity_foreign');
            $table->dropUnique('waste_lines_normal_bucket_unique');
            $table->dropUnique('waste_document_lines_sale_return_line_id_unique');
            $table->dropColumn(['sale_return_line_id', 'normal_lot_id']);
            $table->unique(['waste_document_id', 'lot_id', 'condition'], 'waste_lines_lot_condition_unique');
        });
        DB::statement('ALTER TABLE waste_documents DROP CHECK waste_documents_return_check');
        Schema::table('waste_documents', function (Blueprint $table): void {
            $table->dropForeign('waste_documents_return_scope_foreign');
            $table->dropIndex('waste_documents_return_scope_foreign');
            $table->dropUnique('waste_documents_sale_return_id_unique');
            $table->dropColumn(['sale_return_id', 'sale_return_version']);
        });
        Schema::dropIfExists('sale_return_lines');
        Schema::dropIfExists('sale_returns');
        Schema::dropIfExists('sale_correction_lines');
        Schema::dropIfExists('sale_corrections');
        Schema::table('sale_items', function (Blueprint $table): void {
            $table->dropUnique('sale_items_return_identity_unique');
            $table->dropUnique('sale_items_correction_identity_unique');
        });
    }

    private function header(Blueprint $table, string $prefix): void
    {
        $this->uuid($table, 'id')->primary();
        $table->string('code', 60)->charset('ascii')->collation('ascii_bin')->unique();
        foreach (['sale_id', 'site_id', 'shift_id', 'business_period_id', 'created_by', 'posted_by'] as $column) {
            $this->uuid($table, $column);
        }
        $table->foreign(['sale_id', 'site_id'], $prefix.'_sale_site_foreign')->references(['id', 'site_id'])->on('sales')->restrictOnDelete()->restrictOnUpdate();
        $table->foreign(['site_id', 'shift_id', 'business_period_id'], $prefix.'_shift_scope_foreign')->references(['site_id', 'id', 'business_period_id'])->on('shifts')->restrictOnDelete()->restrictOnUpdate();
        foreach (['created_by', 'posted_by'] as $column) {
            $table->foreign($column)->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
        }
        $table->string('status', 20)->charset('ascii')->collation('ascii_bin')->default('POSTED');
        $table->unsignedInteger('version')->default(1);
        $table->dateTime('posted_at', 6);
        $table->string('reason', 2000);
        $table->text('notes')->nullable();
        $table->char('source_fingerprint', 64)->charset('ascii')->collation('ascii_bin');
        $this->timestamps($table);
        $table->index(['site_id', 'posted_at', 'id'], $prefix.'_site_posted_index');
        $table->index(['sale_id', 'posted_at', 'id'], $prefix.'_sale_posted_index');
    }

    private function basisType(Blueprint $table): void
    {
        $table->string('price_basis_type', 5)->charset('ascii')->collation('ascii_bin')->nullable()->storedAs("CASE WHEN price_basis_id IS NOT NULL THEN 'PRICE' ELSE NULL END");
    }

    private function uuid(Blueprint $table, string $column): ColumnDefinition
    {
        return $table->char($column, 36)->charset('ascii')->collation('ascii_bin');
    }

    private function timestamps(Blueprint $table): void
    {
        $table->dateTime('created_at', 6)->nullable();
        $table->dateTime('updated_at', 6)->nullable();
    }
};
