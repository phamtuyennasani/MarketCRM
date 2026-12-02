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
        Schema::create('opening_balances', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            $table->string('code', 60)->charset('ascii')->collation('ascii_bin')->unique();
            $this->reference($table, 'site_id', 'sites');
            $table->dateTime('opening_at', 6);
            $table->string('status', 20)->charset('ascii')->collation('ascii_bin')->default('DRAFT');
            $table->decimal('total_qty', 18, 3)->default('0.000');
            $table->decimal('counted_total_qty', 18, 3)->nullable();
            $table->boolean('count_confirmed')->default(false);
            $table->json('draft_lines')->nullable();
            $table->text('notes')->nullable();
            $this->reference($table, 'created_by', 'users');
            $this->reference($table, 'posted_by', 'users', true);
            $table->dateTime('posted_at', 6)->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();
            $this->uuid($table, 'posted_site_id')->nullable()->storedAs("CASE WHEN status = 'POSTED' THEN site_id ELSE NULL END")->unique();
            $table->unique(['site_id', 'id'], 'opening_balances_site_id_unique');
        });
        DB::statement("ALTER TABLE opening_balances ADD CONSTRAINT opening_balances_status_check CHECK (status IN ('DRAFT','POSTED','CANCELLED')), ADD CONSTRAINT opening_balances_qty_check CHECK (total_qty >= 0 AND (counted_total_qty IS NULL OR counted_total_qty >= 0)), ADD CONSTRAINT opening_balances_version_check CHECK (version >= 1), ADD CONSTRAINT opening_balances_posted_check CHECK ((status = 'POSTED' AND posted_by IS NOT NULL AND posted_at IS NOT NULL AND count_confirmed = 1 AND counted_total_qty IS NOT NULL AND counted_total_qty = total_qty) OR (status <> 'POSTED' AND posted_by IS NULL AND posted_at IS NULL))");

        Schema::create('lots', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            $table->string('lot_code', 80)->charset('ascii')->collation('ascii_bin')->unique();
            $this->reference($table, 'product_id', 'products');
            $table->string('origin_type', 30)->charset('ascii')->collation('ascii_bin');
            $this->reference($table, 'opening_balance_id', 'opening_balances', true);
            $this->uuid($table, 'origin_receipt_line_id')->nullable(); // FK is added with receipts at B05.
            $this->reference($table, 'supplier_id', 'suppliers', true);
            $table->string('opening_source_ref', 191)->nullable();
            $table->dateTime('origin_received_at', 6)->nullable();
            $table->dateTime('fifo_at', 6);
            $table->boolean('fifo_date_estimated')->default(false);
            $table->string('fifo_estimation_reason', 500)->nullable();
            $table->decimal('original_qty', 18, 3)->default('0.000');
            $table->date('received_local_date')->nullable();
            $table->string('cost_due_timezone', 64)->charset('ascii')->collation('ascii_bin')->default('Asia/Ho_Chi_Minh');
            $table->unsignedInteger('cost_due_days_applied')->nullable();
            $table->date('cost_due_date')->nullable();
            $table->string('cost_status', 20)->charset('ascii')->collation('ascii_bin')->default('PENDING');
            $this->uuid($table, 'current_cost_version_id')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();
            $table->index(['product_id', 'fifo_at', 'id'], 'lots_product_fifo_index');
            $table->index(['cost_status', 'cost_due_date']);
        });
        DB::statement("ALTER TABLE lots ADD CONSTRAINT lots_origin_check CHECK ((origin_type = 'OPENING' AND opening_balance_id IS NOT NULL AND origin_receipt_line_id IS NULL) OR (origin_type = 'SUPPLIER_RECEIPT' AND opening_balance_id IS NULL AND origin_receipt_line_id IS NOT NULL)), ADD CONSTRAINT lots_qty_check CHECK (original_qty >= 0), ADD CONSTRAINT lots_version_check CHECK (version >= 1), ADD CONSTRAINT lots_cost_status_check CHECK ((cost_status = 'PENDING' AND current_cost_version_id IS NULL) OR (cost_status = 'KNOWN' AND current_cost_version_id IS NOT NULL)), ADD CONSTRAINT lots_fifo_estimate_check CHECK (fifo_date_estimated = 0 OR (fifo_estimation_reason IS NOT NULL AND CHAR_LENGTH(TRIM(fifo_estimation_reason)) > 0))");

        Schema::create('lot_cost_versions', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            $this->reference($table, 'lot_id', 'lots');
            $table->decimal('unit_cost', 18, 4);
            $table->unsignedInteger('version');
            $this->reference($table, 'recorded_by', 'users');
            $table->dateTime('recorded_at', 6);
            $table->string('reason', 500);
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();
            $table->unique(['lot_id', 'version'], 'lot_cost_versions_lot_version_unique');
            $table->unique(['lot_id', 'id'], 'lot_cost_versions_lot_id_unique');
        });
        DB::statement('ALTER TABLE lot_cost_versions ADD CONSTRAINT lot_cost_versions_value_check CHECK (unit_cost >= 0 AND version >= 1)');
        Schema::table('lots', function (Blueprint $table): void {
            $table->foreign(['id', 'current_cost_version_id'], 'lots_current_cost_version_foreign')->references(['lot_id', 'id'])->on('lot_cost_versions')->restrictOnDelete()->restrictOnUpdate();
        });

        Schema::create('opening_balance_lines', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            $this->reference($table, 'opening_balance_id', 'opening_balances');
            $table->unsignedInteger('line_no');
            $this->reference($table, 'lot_id', 'lots');
            $table->string('condition', 20)->charset('ascii')->collation('ascii_bin');
            $table->decimal('qty', 18, 3);
            $table->decimal('unit_cost', 18, 4)->nullable();
            $table->text('notes')->nullable();
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();
            $table->unique(['opening_balance_id', 'lot_id', 'condition'], 'opening_balance_lines_lot_condition_unique');
            $table->unique(['opening_balance_id', 'line_no'], 'opening_balance_lines_line_no_unique');
        });
        DB::statement("ALTER TABLE opening_balance_lines ADD CONSTRAINT opening_balance_lines_condition_check CHECK (`condition` IN ('SELLABLE','HOLD')), ADD CONSTRAINT opening_balance_lines_qty_check CHECK (qty > 0 AND line_no >= 1 AND (unit_cost IS NULL OR unit_cost >= 0))");

        Schema::create('stock_locations', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            $table->string('type', 20)->charset('ascii')->collation('ascii_bin')->default('SITE');
            $this->reference($table, 'site_id', 'sites');
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();
            $table->unique('site_id', 'stock_locations_site_unique');
            $table->unique(['site_id', 'id'], 'stock_locations_site_id_unique');
        });
        DB::statement("ALTER TABLE stock_locations ADD CONSTRAINT stock_locations_type_check CHECK (type = 'SITE')");

        Schema::create('stock_balances', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            $this->reference($table, 'location_id', 'stock_locations');
            $this->reference($table, 'lot_id', 'lots');
            $table->string('condition', 20)->charset('ascii')->collation('ascii_bin');
            $table->decimal('qty', 18, 3)->default('0.000');
            $table->unsignedInteger('version')->default(1);
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();
            $table->unique(['location_id', 'lot_id', 'condition'], 'stock_balances_location_lot_condition_unique');
        });
        DB::statement("ALTER TABLE stock_balances ADD CONSTRAINT stock_balances_condition_check CHECK (`condition` IN ('SELLABLE','HOLD')), ADD CONSTRAINT stock_balances_qty_check CHECK (qty >= 0 AND version >= 1)");

        Schema::create('stock_events', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            $table->string('type', 50)->charset('ascii')->collation('ascii_bin');
            $table->string('source_document_type', 80)->charset('ascii')->collation('ascii_bin');
            $this->uuid($table, 'source_document_id');
            $this->reference($table, 'actor_id', 'users');
            $table->dateTime('posted_at', 6);
            $table->char('idempotency_key', 64)->charset('ascii')->collation('ascii_bin')->unique();
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();
            $table->unique(['type', 'source_document_type', 'source_document_id'], 'stock_events_source_unique');
            $table->unique(['id', 'type'], 'stock_events_id_type_unique');
            $table->index(['posted_at', 'id']);
        });
        DB::statement('ALTER TABLE stock_events ADD CONSTRAINT stock_events_type_check CHECK (CHAR_LENGTH(type) > 0 AND CHAR_LENGTH(source_document_type) > 0 AND CHAR_LENGTH(idempotency_key) = 64)');

        Schema::create('stock_movements', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            $this->uuid($table, 'event_id');
            $table->string('event_type', 50)->charset('ascii')->collation('ascii_bin');
            $table->unsignedInteger('line_no');
            $this->reference($table, 'site_id', 'sites');
            $this->uuid($table, 'location_id');
            $this->reference($table, 'lot_id', 'lots');
            $table->string('condition', 20)->charset('ascii')->collation('ascii_bin');
            $table->decimal('qty_delta', 18, 3); // Signed: exits must remain negative.
            $this->uuid($table, 'shift_id')->nullable();
            $this->uuid($table, 'business_period_id')->nullable();
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();
            $table->unique(['event_id', 'line_no'], 'stock_movements_event_line_unique');
            $table->foreign(['event_id', 'event_type'], 'stock_movements_event_foreign')->references(['id', 'type'])->on('stock_events')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['site_id', 'location_id'], 'stock_movements_site_location_foreign')->references(['site_id', 'id'])->on('stock_locations')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['site_id', 'shift_id', 'business_period_id'], 'stock_movements_site_shift_period_foreign')->references(['site_id', 'id', 'business_period_id'])->on('shifts')->restrictOnDelete()->restrictOnUpdate();
            $table->index(['location_id', 'lot_id', 'condition', 'id'], 'stock_movements_ledger_index');
        });
        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_condition_check CHECK (`condition` IN ('SELLABLE','HOLD')), ADD CONSTRAINT stock_movements_qty_check CHECK (qty_delta <> 0 AND line_no >= 1), ADD CONSTRAINT stock_movements_shift_check CHECK ((event_type = 'OPENING' AND shift_id IS NULL AND business_period_id IS NULL) OR (event_type <> 'OPENING' AND shift_id IS NOT NULL AND business_period_id IS NOT NULL))");
    }

    public function down(): void
    {
        foreach (['stock_movements', 'stock_events', 'stock_balances', 'stock_locations', 'opening_balance_lines'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('lots', fn (Blueprint $table) => $table->dropForeign('lots_current_cost_version_foreign'));
        Schema::dropIfExists('lot_cost_versions');
        Schema::dropIfExists('lots');
        Schema::dropIfExists('opening_balances');
    }

    private function uuid(Blueprint $table, string $column): ColumnDefinition
    {
        return $table->char($column, 36)->charset('ascii')->collation('ascii_bin');
    }

    private function reference(Blueprint $table, string $column, string $parent, bool $nullable = false): void
    {
        $this->uuid($table, $column)->nullable($nullable);
        $table->foreign($column)->references('id')->on($parent)->restrictOnDelete()->restrictOnUpdate();
    }
};
