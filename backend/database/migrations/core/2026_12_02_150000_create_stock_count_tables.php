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
        Schema::table('attachments', function (Blueprint $table): void {
            $table->string('bound_source_type', 32)->charset('ascii')->collation('ascii_bin')->nullable();
            $this->uuid($table, 'bound_source_id')->nullable();
            $table->index(['bound_source_type', 'bound_source_id'], 'attachments_bound_source_index');
        });
        DB::statement("ALTER TABLE attachments ADD CONSTRAINT attachments_bound_source_check CHECK ((bound_source_type IS NULL AND bound_source_id IS NULL) OR (bound_source_type IS NOT NULL AND bound_source_id IS NOT NULL AND bound_source_type IN ('WASTE_DOCUMENT','STOCK_COUNT','STOCK_CONDITION_CHANGE')))");
        Schema::table('stock_balances', function (Blueprint $table): void {
            $table->unique(['id', 'location_id', 'lot_id', 'condition'], 'stock_balances_count_identity_unique');
        });
        Schema::create('stock_counts', function (Blueprint $table): void {
            $this->identity($table);
            $this->scope($table, 'stock_counts');
            $table->string('status', 20)->charset('ascii')->collation('ascii_bin')->default('DRAFT');
            $table->unsignedInteger('version')->default(1);
            $this->reference($table, 'created_by', 'users');
            $table->dateTime('started_at', 6);
            $table->dateTime('cutoff_at', 6);
            $table->json('source_manifest');
            $table->json('cutoff_totals');
            $table->decimal('cutoff_total_qty', 18, 3);
            $table->decimal('cutoff_sales_qty', 18, 3);
            $table->decimal('cutoff_sales_amount', 20, 0);
            $table->char('cutoff_fingerprint', 64)->charset('ascii')->collation('ascii_bin');
            $table->json('attachment_ids');
            foreach (['submitted', 'approved', 'posting', 'posted', 'cancelled', 'returned'] as $transition) {
                $this->reference($table, $transition.'_by', 'users', true);
                $table->dateTime($transition.'_at', 6)->nullable();
            }
            $table->unsignedInteger('approved_version')->nullable();
            $table->char('approved_fingerprint', 64)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->string('cancel_reason', 2000)->nullable();
            $table->string('return_reason', 2000)->nullable();
            $table->text('notes')->nullable();
            $this->uuid($table, 'active_shift_id')->nullable()->storedAs("CASE WHEN status IN ('DRAFT','SUBMITTED','APPROVED','POSTING') THEN shift_id ELSE NULL END")->unique();
            $table->unique(['id', 'site_id', 'shift_id', 'business_period_id'], 'stock_counts_full_scope_unique');
            $table->index(['site_id', 'started_at', 'id']);
            $this->timestamps($table);
        });
        DB::statement("ALTER TABLE stock_counts ADD CONSTRAINT stock_counts_values_check CHECK (version >= 1 AND cutoff_total_qty >= 0 AND cutoff_sales_qty >= 0 AND cutoff_sales_amount >= 0), ADD CONSTRAINT stock_counts_status_check CHECK (status IN ('DRAFT','SUBMITTED','APPROVED','POSTING','POSTED','CANCELLED')), ADD CONSTRAINT stock_counts_fingerprint_check CHECK (cutoff_fingerprint REGEXP '^[0-9a-f]{64}$' AND (approved_fingerprint IS NULL OR approved_fingerprint REGEXP '^[0-9a-f]{64}$')), ADD CONSTRAINT stock_counts_approved_check CHECK ((approved_version IS NULL AND approved_by IS NULL AND approved_at IS NULL AND approved_fingerprint IS NULL) OR (approved_version IS NOT NULL AND approved_version >= 1 AND approved_by IS NOT NULL AND approved_at IS NOT NULL AND approved_fingerprint IS NOT NULL))");
        foreach (['submitted', 'posting', 'posted', 'cancelled', 'returned'] as $transition) {
            DB::statement("ALTER TABLE stock_counts ADD CONSTRAINT stock_counts_{$transition}_pair_check CHECK (({$transition}_by IS NULL AND {$transition}_at IS NULL) OR ({$transition}_by IS NOT NULL AND {$transition}_at IS NOT NULL))");
        }
        Schema::create('stock_count_lines', function (Blueprint $table): void {
            $this->lineIdentity($table, 'stock_count_id', 'stock_counts', 'count_lines');
            $table->decimal('book_qty', 18, 3);
            $this->uuid($table, 'book_balance_id')->nullable();
            $table->unsignedInteger('book_balance_version')->nullable();
            $table->decimal('actual_qty', 18, 3)->nullable();
            $table->decimal('new_waste_qty', 18, 3)->default('0.000');
            $table->decimal('expected_qty', 18, 3)->storedAs('book_qty - new_waste_qty');
            $table->decimal('adjustment_qty', 18, 3)->nullable()->storedAs('CASE WHEN actual_qty IS NULL THEN NULL ELSE actual_qty - (book_qty - new_waste_qty) END');
            $this->reference($table, 'waste_reason_id', 'reasons', true);
            $this->reference($table, 'adjustment_reason_id', 'reasons', true);
            $table->string('verification_note', 2000)->nullable();
            $table->foreign(['book_balance_id', 'location_id', 'lot_id', 'condition'], 'count_lines_book_balance_foreign')->references(['id', 'location_id', 'lot_id', 'condition'])->on('stock_balances')->restrictOnDelete()->restrictOnUpdate();
            $table->unique(['id', 'stock_count_id', 'site_id', 'location_id', 'lot_id', 'condition'], 'count_lines_source_identity_unique');
            $table->text('notes')->nullable();
            $this->timestamps($table);
        });
        DB::statement('ALTER TABLE stock_count_lines ADD CONSTRAINT count_lines_values_check CHECK (book_qty >= 0 AND (actual_qty IS NULL OR actual_qty >= 0) AND new_waste_qty >= 0 AND new_waste_qty <= book_qty), ADD CONSTRAINT count_lines_balance_check CHECK ((book_balance_id IS NULL AND book_balance_version IS NULL AND book_qty = 0) OR (book_balance_id IS NOT NULL AND book_balance_version IS NOT NULL AND book_balance_version >= 1)), ADD CONSTRAINT count_lines_reason_check CHECK ((new_waste_qty = 0 OR waste_reason_id IS NOT NULL) AND (adjustment_qty IS NULL OR adjustment_qty = 0 OR adjustment_reason_id IS NOT NULL)), ADD CONSTRAINT count_lines_positive_check CHECK (adjustment_qty IS NULL OR adjustment_qty <= 0 OR (verification_note IS NOT NULL AND CHAR_LENGTH(TRIM(verification_note)) > 0))');

        Schema::create('waste_documents', function (Blueprint $table): void {
            $this->postedHeader($table, 'waste_documents');
            $table->decimal('total_qty', 18, 3);
            $this->uuid($table, 'stock_count_id')->nullable()->unique();
            $table->unsignedInteger('stock_count_version')->nullable();
            $table->json('attachment_ids');
            $table->foreign(['stock_count_id', 'site_id', 'shift_id', 'business_period_id'], 'waste_documents_count_scope_foreign')->references(['id', 'site_id', 'shift_id', 'business_period_id'])->on('stock_counts')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE waste_documents ADD CONSTRAINT waste_documents_qty_check CHECK (total_qty > 0), ADD CONSTRAINT waste_documents_count_check CHECK ((stock_count_id IS NULL AND stock_count_version IS NULL) OR (stock_count_id IS NOT NULL AND stock_count_version IS NOT NULL AND stock_count_version >= 1))');
        Schema::create('waste_document_lines', function (Blueprint $table): void {
            $this->lineIdentity($table, 'waste_document_id', 'waste_documents', 'waste_lines');
            $table->decimal('qty', 18, 3);
            $table->decimal('before_qty', 18, 3);
            $table->decimal('after_qty', 18, 3);
            $this->reference($table, 'reason_id', 'reasons');
            $this->reference($table, 'stock_count_line_id', 'stock_count_lines', true);
            $table->text('notes')->nullable();
            $this->timestamps($table);
        });
        DB::statement('ALTER TABLE waste_document_lines ADD CONSTRAINT waste_lines_qty_check CHECK (qty > 0 AND before_qty >= 0 AND after_qty >= 0 AND after_qty = before_qty - qty)');

        Schema::create('stock_condition_changes', function (Blueprint $table): void {
            $this->postedHeader($table, 'stock_condition_changes');
            $table->string('from_condition', 16)->charset('ascii')->collation('ascii_bin');
            $table->string('to_condition', 16)->charset('ascii')->collation('ascii_bin');
            $table->string('reason', 1000);
            $table->decimal('total_qty', 18, 3);
            $table->json('attachment_ids');
        });
        DB::statement("ALTER TABLE stock_condition_changes ADD CONSTRAINT condition_changes_values_check CHECK (from_condition IN ('SELLABLE','HOLD') AND to_condition IN ('SELLABLE','HOLD') AND from_condition <> to_condition AND total_qty > 0 AND CHAR_LENGTH(TRIM(reason)) > 0)");
        Schema::create('stock_condition_change_lines', function (Blueprint $table): void {
            $this->lineIdentity($table, 'stock_condition_change_id', 'stock_condition_changes', 'condition_lines', false);
            $table->decimal('qty', 18, 3);
            foreach (['from_before_qty', 'from_after_qty', 'to_before_qty', 'to_after_qty'] as $name) {
                $table->decimal($name, 18, 3);
            }
            $table->text('notes')->nullable();
            $this->timestamps($table);
        });
        DB::statement('ALTER TABLE stock_condition_change_lines ADD CONSTRAINT condition_lines_qty_check CHECK (qty > 0 AND from_before_qty >= 0 AND from_after_qty >= 0 AND to_before_qty >= 0 AND to_after_qty >= 0 AND from_after_qty = from_before_qty - qty AND to_after_qty = to_before_qty + qty)');

        Schema::create('inventory_adjustments', function (Blueprint $table): void {
            $this->postedHeader($table, 'inventory_adjustments');
            $this->uuid($table, 'stock_count_id')->unique();
            $table->unsignedInteger('stock_count_version');
            $table->decimal('total_qty_delta', 18, 3);
            $table->foreign(['stock_count_id', 'site_id', 'shift_id', 'business_period_id'], 'adjustments_count_scope_foreign')->references(['id', 'site_id', 'shift_id', 'business_period_id'])->on('stock_counts')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE inventory_adjustments ADD CONSTRAINT adjustments_count_version_check CHECK (stock_count_version >= 1)');
        Schema::create('inventory_adjustment_lines', function (Blueprint $table): void {
            $this->lineIdentity($table, 'inventory_adjustment_id', 'inventory_adjustments', 'adjustment_lines');
            $this->reference($table, 'stock_count_line_id', 'stock_count_lines');
            $table->decimal('before_qty', 18, 3);
            $table->decimal('qty_delta', 18, 3);
            $table->decimal('after_qty', 18, 3);
            $this->reference($table, 'reason_id', 'reasons');
            $table->string('verification_note', 2000)->nullable();
            $table->text('notes')->nullable();
            $this->timestamps($table);
        });
        DB::statement('ALTER TABLE inventory_adjustment_lines ADD CONSTRAINT adjustment_lines_qty_check CHECK (qty_delta <> 0 AND before_qty >= 0 AND after_qty >= 0 AND after_qty = before_qty + qty_delta), ADD CONSTRAINT adjustment_lines_positive_check CHECK (qty_delta < 0 OR (verification_note IS NOT NULL AND CHAR_LENGTH(TRIM(verification_note)) > 0))');

        Schema::create('shift_close_snapshots', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            $this->scope($table, 'close_snapshots');
            $table->unique('shift_id');
            $this->uuid($table, 'stock_count_id')->unique();
            $table->unsignedInteger('stock_count_version');
            $this->reference($table, 'closed_by', 'users');
            foreach (['closed_at', 'cutoff_at', 'cost_snapshot_at'] as $name) {
                $table->dateTime($name, 6);
            }
            foreach (['cutoff_total_qty', 'cutoff_sales_qty', 'actual_total_qty', 'new_waste_total_qty', 'adjustment_total_qty'] as $name) {
                $table->decimal($name, 18, 3);
            }
            $table->decimal('cutoff_sales_amount', 20, 0);
            foreach (['book_rows', 'actual_rows', 'cutoff_totals', 'source_manifest', 'close_event_ids'] as $name) {
                $table->json($name);
            }
            $table->char('snapshot_fingerprint', 64)->charset('ascii')->collation('ascii_bin');
            $table->unsignedInteger('version')->default(1);
            $table->foreign(['stock_count_id', 'site_id', 'shift_id', 'business_period_id'], 'close_snapshots_count_scope_foreign')->references(['id', 'site_id', 'shift_id', 'business_period_id'])->on('stock_counts')->restrictOnDelete()->restrictOnUpdate();
            $this->timestamps($table);
        });
        DB::statement("ALTER TABLE shift_close_snapshots ADD CONSTRAINT close_snapshots_values_check CHECK (version = 1 AND stock_count_version >= 1 AND cutoff_total_qty >= 0 AND cutoff_sales_qty >= 0 AND cutoff_sales_amount >= 0 AND actual_total_qty >= 0 AND new_waste_total_qty >= 0 AND actual_total_qty = cutoff_total_qty - new_waste_total_qty + adjustment_total_qty), ADD CONSTRAINT close_snapshots_fingerprint_check CHECK (snapshot_fingerprint REGEXP '^[0-9a-f]{64}$')");
        Schema::create('shift_close_cost_lots', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            $this->reference($table, 'shift_close_snapshot_id', 'shift_close_snapshots');
            $this->reference($table, 'lot_id', 'lots');
            $table->string('cost_status', 16)->charset('ascii')->collation('ascii_bin');
            $this->uuid($table, 'cost_version_id')->nullable();
            $table->unsignedInteger('cost_version_number')->nullable();
            $table->dateTime('cost_recorded_at', 6)->nullable();
            $table->foreign(['lot_id', 'cost_version_id'], 'close_cost_lots_version_foreign')->references(['lot_id', 'id'])->on('lot_cost_versions')->restrictOnDelete()->restrictOnUpdate();
            $table->unique(['shift_close_snapshot_id', 'lot_id'], 'close_cost_lots_snapshot_lot_unique');
            $this->timestamps($table);
        });
        DB::statement("ALTER TABLE shift_close_cost_lots ADD CONSTRAINT close_cost_lots_status_check CHECK ((cost_status = 'PENDING' AND cost_version_id IS NULL AND cost_version_number IS NULL AND cost_recorded_at IS NULL) OR (cost_status = 'KNOWN' AND cost_version_id IS NOT NULL AND cost_version_number IS NOT NULL AND cost_version_number >= 1 AND cost_recorded_at IS NOT NULL))");
        foreach (['waste_documents', 'stock_condition_changes', 'inventory_adjustments'] as $name) {
            DB::statement("ALTER TABLE {$name} ADD CONSTRAINT {$name}_posted_check CHECK (status = 'POSTED' AND version >= 1)");
        }
        foreach (['stock_count_lines', 'waste_document_lines', 'inventory_adjustment_lines'] as $name) {
            DB::statement("ALTER TABLE {$name} ADD CONSTRAINT {$name}_identity_check CHECK (line_no >= 1 AND `condition` IN ('SELLABLE','HOLD'))");
        }
        DB::statement('ALTER TABLE stock_condition_change_lines ADD CONSTRAINT condition_lines_number_check CHECK (line_no >= 1)');
    }

    public function down(): void
    {
        foreach (['shift_close_cost_lots', 'shift_close_snapshots', 'inventory_adjustment_lines', 'inventory_adjustments', 'stock_condition_change_lines', 'stock_condition_changes', 'waste_document_lines', 'waste_documents', 'stock_count_lines', 'stock_counts'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('stock_balances', fn (Blueprint $table) => $table->dropUnique('stock_balances_count_identity_unique'));
        DB::statement('ALTER TABLE attachments DROP CHECK attachments_bound_source_check');
        Schema::table('attachments', function (Blueprint $table): void {
            $table->dropIndex('attachments_bound_source_index');
            $table->dropColumn(['bound_source_type', 'bound_source_id']);
        });
    }

    private function uuid(Blueprint $table, string $name): ColumnDefinition
    {
        return $table->char($name, 36)->charset('ascii')->collation('ascii_bin');
    }

    private function reference(Blueprint $table, string $name, string $parent, bool $nullable = false): void
    {
        $this->uuid($table, $name)->nullable($nullable);
        $table->foreign($name)->references('id')->on($parent)->restrictOnDelete()->restrictOnUpdate();
    }

    private function identity(Blueprint $table): void
    {
        $this->uuid($table, 'id')->primary();
        $table->string('code', 60)->charset('ascii')->collation('ascii_bin')->unique();
    }

    private function scope(Blueprint $table, string $prefix): void
    {
        foreach (['site_id', 'shift_id', 'business_period_id'] as $name) {
            $this->uuid($table, $name);
        }
        $table->foreign(['site_id', 'shift_id', 'business_period_id'], $prefix.'_scope_foreign')->references(['site_id', 'id', 'business_period_id'])->on('shifts')->restrictOnDelete()->restrictOnUpdate();
        $table->unique(['id', 'site_id'], $prefix.'_id_site_unique');
    }

    private function postedHeader(Blueprint $table, string $name): void
    {
        $this->identity($table);
        $this->scope($table, $name);
        $table->string('status', 20)->charset('ascii')->collation('ascii_bin')->default('POSTED');
        $table->unsignedInteger('version')->default(1);
        $this->reference($table, 'created_by', 'users');
        $this->reference($table, 'posted_by', 'users');
        $table->dateTime('posted_at', 6);
        $table->text('notes')->nullable();
        $this->timestamps($table);
        $table->index(['site_id', 'posted_at', 'id']);
    }

    private function lineIdentity(Blueprint $table, string $parentColumn, string $parent, string $prefix, bool $condition = true): void
    {
        $this->uuid($table, 'id')->primary();
        $this->uuid($table, $parentColumn);
        $this->uuid($table, 'site_id');
        $this->uuid($table, 'location_id');
        $this->uuid($table, 'lot_id');
        $this->uuid($table, 'product_id');
        $table->unsignedInteger('line_no');
        if ($condition) {
            $table->string('condition', 16)->charset('ascii')->collation('ascii_bin');
        }
        $table->foreign([$parentColumn, 'site_id'], $prefix.'_parent_site_foreign')->references(['id', 'site_id'])->on($parent)->restrictOnDelete()->restrictOnUpdate();
        $table->foreign(['site_id', 'location_id'], $prefix.'_location_foreign')->references(['site_id', 'id'])->on('stock_locations')->restrictOnDelete()->restrictOnUpdate();
        $table->foreign(['lot_id', 'product_id'], $prefix.'_lot_product_foreign')->references(['id', 'product_id'])->on('lots')->restrictOnDelete()->restrictOnUpdate();
        $table->unique([$parentColumn, 'line_no'], $prefix.'_line_number_unique');
        $table->unique($condition ? [$parentColumn, 'lot_id', 'condition'] : [$parentColumn, 'lot_id'], $prefix.'_lot_condition_unique');
    }

    private function timestamps(Blueprint $table): void
    {
        $table->dateTime('created_at', 6)->nullable();
        $table->dateTime('updated_at', 6)->nullable();
    }
};
