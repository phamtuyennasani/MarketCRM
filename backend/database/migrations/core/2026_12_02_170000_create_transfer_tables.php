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
        Schema::table('lots', fn (Blueprint $table) => $table->unique(['id', 'product_id'], 'lots_transfer_product_unique'));
        Schema::table('stock_counts', fn (Blueprint $table) => $table->unique(['id', 'site_id'], 'stock_counts_physical_scope_unique'));
        Schema::create('transfers', function (Blueprint $table): void {
            $this->identity($table);
            $this->reference($table, 'source_site_id', 'sites');
            $this->reference($table, 'destination_site_id', 'sites');
            $this->ascii($table, 'status', 24)->default('DRAFT');
            $table->unsignedInteger('version')->default(1);
            $this->reference($table, 'created_by', 'users');
            $table->text('notes')->nullable();
            $this->uuid($table, 'dispatch_shift_id')->nullable();
            $this->uuid($table, 'dispatch_business_period_id')->nullable();
            $this->reference($table, 'dispatched_by', 'users', true);
            $table->dateTime('dispatched_at', 6)->nullable();
            $table->unsignedInteger('dispatched_version')->nullable();
            $this->reference($table, 'cancelled_by', 'users', true);
            $table->dateTime('cancelled_at', 6)->nullable();
            $table->string('cancellation_reason', 2000)->nullable();
            $this->timestamps($table);
            $table->unique(['id', 'source_site_id', 'destination_site_id'], 'transfers_endpoints_unique');
            $table->unique(['id', 'destination_site_id'], 'transfers_destination_unique');
            $table->foreign(['source_site_id', 'dispatch_shift_id', 'dispatch_business_period_id'], 'transfers_dispatch_shift_foreign')->references(['site_id', 'id', 'business_period_id'])->on('shifts')->restrictOnDelete()->restrictOnUpdate();
            $table->index(['source_site_id', 'status', 'id'], 'transfers_source_status_index');
            $table->index(['destination_site_id', 'status', 'id'], 'transfers_destination_status_index');
        });
        DB::statement("ALTER TABLE transfers ADD CONSTRAINT transfers_scope_check CHECK (source_site_id <> destination_site_id AND version >= 1), ADD CONSTRAINT transfers_status_check CHECK ((status IN ('DRAFT','CANCELLED') AND dispatch_shift_id IS NULL AND dispatch_business_period_id IS NULL AND dispatched_by IS NULL AND dispatched_at IS NULL AND dispatched_version IS NULL) OR (status IN ('POSTING','IN_TRANSIT','PARTIALLY_RECEIVED','DISCREPANCY','COMPLETED') AND dispatch_shift_id IS NOT NULL AND dispatch_business_period_id IS NOT NULL AND dispatched_by IS NOT NULL AND dispatched_at IS NOT NULL AND dispatched_version IS NOT NULL AND dispatched_version >= 1 AND dispatched_version <= version)), ADD CONSTRAINT transfers_cancel_check CHECK ((status = 'CANCELLED' AND cancelled_by IS NOT NULL AND cancelled_at IS NOT NULL AND cancellation_reason IS NOT NULL AND CHAR_LENGTH(TRIM(cancellation_reason)) > 0) OR (status <> 'CANCELLED' AND cancelled_by IS NULL AND cancelled_at IS NULL AND cancellation_reason IS NULL))");
        Schema::create('transfer_lines', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            $this->reference($table, 'transfer_id', 'transfers');
            $this->uuid($table, 'lot_id');
            $this->uuid($table, 'product_id');
            $table->unsignedInteger('line_no');
            $table->decimal('planned_qty', 18, 3);
            $table->decimal('dispatched_qty', 18, 3)->nullable();
            $this->timestamps($table);
            $table->unique(['transfer_id', 'line_no'], 'transfer_lines_number_unique');
            $table->unique(['transfer_id', 'lot_id'], 'transfer_lines_lot_unique');
            $table->unique(['transfer_id', 'id', 'lot_id', 'product_id'], 'transfer_lines_identity_unique');
            $table->foreign(['lot_id', 'product_id'], 'transfer_lines_product_foreign')->references(['id', 'product_id'])->on('lots')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE transfer_lines ADD CONSTRAINT transfer_lines_qty_check CHECK (line_no >= 1 AND planned_qty > 0 AND (dispatched_qty IS NULL OR dispatched_qty > 0))');
        Schema::create('transfer_receipts', function (Blueprint $table): void {
            $this->postedHeader($table, 'receipt');
            $this->ascii($table, 'receipt_ref', 128);
            $table->boolean('inspection_completed')->default(false);
            foreach (['total_declared_qty', 'total_accepted_qty', 'total_excess_qty'] as $column) {
                $table->decimal($column, 18, 3);
            }
            $table->unique(['transfer_id', 'receipt_ref'], 'transfer_receipts_ref_unique');
        });
        DB::statement('ALTER TABLE transfer_receipts ADD CONSTRAINT transfer_receipts_qty_check CHECK (total_declared_qty > 0 AND total_accepted_qty >= 0 AND total_excess_qty >= 0 AND total_declared_qty = total_accepted_qty + total_excess_qty AND CHAR_LENGTH(receipt_ref) > 0)');
        Schema::create('transfer_receipt_lines', function (Blueprint $table): void {
            $this->sourceLine($table, 'receipt_lines');
            $this->uuid($table, 'transfer_receipt_id');
            foreach (['declared_qty', 'accepted_qty', 'excess_qty'] as $column) {
                $table->decimal($column, 18, 3);
            }
            $table->string('observed_location', 500)->nullable();
            $table->string('reason', 2000)->nullable();
            $this->timestamps($table);
            $table->unique(['transfer_receipt_id', 'line_no'], 'transfer_receipt_lines_number_unique');
            $table->unique(['transfer_receipt_id', 'transfer_line_id'], 'transfer_receipt_lines_origin_unique');
            $table->unique(['id', 'transfer_id', 'transfer_line_id', 'lot_id', 'product_id'], 'transfer_receipt_lines_identity_unique');
            $table->foreign(['transfer_receipt_id', 'transfer_id'], 'transfer_receipt_lines_parent_foreign')->references(['id', 'transfer_id'])->on('transfer_receipts')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE transfer_receipt_lines ADD CONSTRAINT transfer_receipt_lines_qty_check CHECK (declared_qty > 0 AND accepted_qty >= 0 AND excess_qty >= 0 AND declared_qty = accepted_qty + excess_qty AND (excess_qty = 0 OR (observed_location IS NOT NULL AND CHAR_LENGTH(TRIM(observed_location)) > 0 AND reason IS NOT NULL AND CHAR_LENGTH(TRIM(reason)) > 0)))');
        Schema::create('transfer_receipt_allocations', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            $this->reference($table, 'transfer_receipt_line_id', 'transfer_receipt_lines');
            $table->unsignedInteger('line_no');
            $this->ascii($table, 'condition', 16);
            $table->decimal('qty', 18, 3);
            $this->timestamps($table);
            $table->unique(['transfer_receipt_line_id', 'line_no'], 'transfer_allocations_number_unique');
            $table->unique(['transfer_receipt_line_id', 'condition'], 'transfer_allocations_condition_unique');
        });
        DB::statement("ALTER TABLE transfer_receipt_allocations ADD CONSTRAINT transfer_allocations_values_check CHECK (line_no >= 1 AND `condition` IN ('SELLABLE','HOLD') AND qty > 0)");
        Schema::create('transfer_inspections', function (Blueprint $table): void {
            $this->postedHeader($table, 'inspection');
            $table->json('source_manifest');
        });
        Schema::create('transfer_inspection_lines', function (Blueprint $table): void {
            $this->sourceLine($table, 'inspection_lines');
            $this->uuid($table, 'transfer_inspection_id');
            foreach (['transit_qty', 'free_qty', 'accepted_qty', 'represented_short_qty', 'short_qty'] as $column) {
                $table->decimal($column, 18, 3);
            }
            $table->json('source_manifest');
            $this->timestamps($table);
            $table->unique(['transfer_inspection_id', 'line_no'], 'transfer_inspection_lines_number_unique');
            $table->unique(['transfer_inspection_id', 'transfer_line_id'], 'transfer_inspection_lines_origin_unique');
            $table->unique(['id', 'transfer_id', 'transfer_line_id', 'lot_id', 'product_id'], 'transfer_inspection_lines_identity_unique');
            $table->foreign(['transfer_inspection_id', 'transfer_id'], 'transfer_inspection_lines_parent_foreign')->references(['id', 'transfer_id'])->on('transfer_inspections')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE transfer_inspection_lines ADD CONSTRAINT transfer_inspection_lines_qty_check CHECK (transit_qty >= 0 AND free_qty >= 0 AND free_qty <= transit_qty AND accepted_qty >= 0 AND represented_short_qty >= 0 AND short_qty >= 0 AND represented_short_qty + short_qty <= transit_qty)');
        Schema::create('transfer_discrepancies', function (Blueprint $table): void {
            $this->sourceLine($table, 'discrepancies');
            $this->uuid($table, 'destination_site_id');
            $this->ascii($table, 'type', 8);
            $this->uuid($table, 'transfer_receipt_line_id')->nullable();
            $this->uuid($table, 'transfer_inspection_line_id')->nullable();
            $table->decimal('declared_qty', 18, 3);
            $table->decimal('unresolved_qty', 18, 3);
            $this->ascii($table, 'status', 16)->default('OPEN');
            $table->string('observed_location', 500)->nullable();
            $table->string('reason', 2000);
            $this->reference($table, 'created_by', 'users');
            $this->uuid($table, 'shift_id');
            $this->uuid($table, 'business_period_id');
            $table->unsignedInteger('version')->default(1);
            $this->timestamps($table);
            $table->unique('transfer_receipt_line_id', 'transfer_discrepancies_receipt_unique');
            $table->unique('transfer_inspection_line_id', 'transfer_discrepancies_inspection_unique');
            $table->unique(['id', 'transfer_id', 'transfer_line_id', 'lot_id', 'product_id', 'type'], 'transfer_discrepancies_waste_identity_unique');
            $table->foreign(['transfer_id', 'destination_site_id'], 'transfer_discrepancies_destination_foreign')->references(['id', 'destination_site_id'])->on('transfers')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['destination_site_id', 'shift_id', 'business_period_id'], 'transfer_discrepancies_shift_foreign')->references(['site_id', 'id', 'business_period_id'])->on('shifts')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['transfer_receipt_line_id', 'transfer_id', 'transfer_line_id', 'lot_id', 'product_id'], 'transfer_discrepancies_receipt_foreign')->references(['id', 'transfer_id', 'transfer_line_id', 'lot_id', 'product_id'])->on('transfer_receipt_lines')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['transfer_inspection_line_id', 'transfer_id', 'transfer_line_id', 'lot_id', 'product_id'], 'transfer_discrepancies_inspection_foreign')->references(['id', 'transfer_id', 'transfer_line_id', 'lot_id', 'product_id'])->on('transfer_inspection_lines')->restrictOnDelete()->restrictOnUpdate();
            $table->index(['destination_site_id', 'type', 'status', 'lot_id'], 'transfer_discrepancies_observations_index');
        });
        DB::statement("ALTER TABLE transfer_discrepancies ADD CONSTRAINT transfer_discrepancies_values_check CHECK (declared_qty > 0 AND unresolved_qty >= 0 AND unresolved_qty <= declared_qty AND version >= 1 AND CHAR_LENGTH(TRIM(reason)) > 0 AND ((status = 'OPEN' AND unresolved_qty > 0) OR (status = 'RESOLVED' AND unresolved_qty = 0)) AND ((type = 'EXCESS' AND transfer_receipt_line_id IS NOT NULL AND transfer_inspection_line_id IS NULL AND observed_location IS NOT NULL AND CHAR_LENGTH(TRIM(observed_location)) > 0) OR (type = 'SHORT' AND transfer_receipt_line_id IS NULL AND transfer_inspection_line_id IS NOT NULL)))");
        Schema::create('transfer_transit_wastes', function (Blueprint $table): void {
            $this->identity($table);
            foreach (['transfer_id', 'transfer_line_id', 'lot_id', 'product_id', 'discrepancy_id'] as $column) {
                $this->uuid($table, $column);
            }
            $this->reference($table, 'responsibility_site_id', 'sites');
            $this->uuid($table, 'shift_id');
            $this->uuid($table, 'business_period_id');
            $this->ascii($table, 'status', 16)->default('POSTED');
            $table->unsignedInteger('version')->default(1);
            $this->reference($table, 'created_by', 'users');
            $this->reference($table, 'posted_by', 'users');
            $table->dateTime('posted_at', 6);
            $table->decimal('qty', 18, 3);
            $this->reference($table, 'reason_id', 'reasons');
            $this->fingerprint($table);
            $table->text('notes')->nullable();
            $this->ascii($table, 'discrepancy_type', 8)->storedAs("'SHORT'");
            $this->timestamps($table);
            $table->foreign(['transfer_id', 'transfer_line_id', 'lot_id', 'product_id'], 'transfer_wastes_origin_foreign')->references(['transfer_id', 'id', 'lot_id', 'product_id'])->on('transfer_lines')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['discrepancy_id', 'transfer_id', 'transfer_line_id', 'lot_id', 'product_id', 'discrepancy_type'], 'transfer_wastes_discrepancy_foreign')->references(['id', 'transfer_id', 'transfer_line_id', 'lot_id', 'product_id', 'type'])->on('transfer_discrepancies')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['responsibility_site_id', 'shift_id', 'business_period_id'], 'transfer_wastes_shift_foreign')->references(['site_id', 'id', 'business_period_id'])->on('shifts')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement("ALTER TABLE transfer_transit_wastes ADD CONSTRAINT transfer_wastes_values_check CHECK (status IN ('POSTING','POSTED') AND version = 1 AND qty > 0 AND source_fingerprint REGEXP '^[a-f0-9]{64}$')");
        Schema::create('transfer_discrepancy_links', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            $this->reference($table, 'transfer_discrepancy_id', 'transfer_discrepancies');
            $this->ascii($table, 'type', 32);
            $this->uuid($table, 'source_document_id');
            $this->uuid($table, 'source_line_id');
            $table->decimal('qty', 18, 3);
            $this->timestamps($table);
            $table->unique(['transfer_discrepancy_id', 'type', 'source_document_id', 'source_line_id'], 'transfer_links_source_unique');
        });
        DB::statement("ALTER TABLE transfer_discrepancy_links ADD CONSTRAINT transfer_links_values_check CHECK (type IN ('RECEIVE_ADDITIONAL','TRANSIT_WASTE') AND qty > 0)");
        Schema::create('stock_count_physical_lots', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            $this->uuid($table, 'stock_count_id');
            $this->uuid($table, 'site_id');
            $this->reference($table, 'lot_id', 'lots');
            $table->decimal('excluded_qty', 18, 3);
            $table->json('observation_manifest');
            $table->decimal('physical_qty', 18, 3)->nullable();
            $table->boolean('separation_confirmed')->default(false);
            $this->timestamps($table);
            $table->unique(['stock_count_id', 'lot_id'], 'stock_count_physical_lots_count_lot_unique');
            $table->foreign(['stock_count_id', 'site_id'], 'stock_count_physical_lots_scope_foreign')->references(['id', 'site_id'])->on('stock_counts')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE stock_count_physical_lots ADD CONSTRAINT stock_count_physical_lots_qty_check CHECK (excluded_qty > 0 AND (physical_qty IS NULL OR physical_qty >= excluded_qty) AND (separation_confirmed = 0 OR physical_qty IS NOT NULL))');
        Schema::table('shift_close_snapshots', fn (Blueprint $table) => $table->json('physical_lots')->nullable());
        foreach (['transfer_receipts', 'transfer_inspections'] as $table) {
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_posted_check CHECK (status IN ('POSTING','POSTED') AND version = 1 AND source_fingerprint REGEXP '^[a-f0-9]{64}$')");
        }
        foreach (['transfer_receipt_lines', 'transfer_inspection_lines', 'transfer_discrepancies'] as $table) {
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_number_check CHECK (line_no >= 1)");
        }
        $this->upgradeLocations();
    }

    public function down(): void
    {
        foreach (['transfers', 'transfer_receipts', 'transfer_inspections', 'transfer_transit_wastes', 'stock_count_physical_lots'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException('M07 rollback refused: transfer/observation history exists. Use a reviewed forward migration or restore; no history was deleted.');
            }
        }
        if (DB::table('stock_locations')->where('type', 'TRANSIT')->exists() || DB::table('stock_movements')->where('location_type', 'TRANSIT')->exists()) {
            throw new RuntimeException('M07 rollback refused: TRANSIT locations/history exist, even when their balance is zero.');
        }
        if (DB::table('shift_close_snapshots')->whereRaw('JSON_LENGTH(physical_lots) > 0')->exists()) {
            throw new RuntimeException('M07 rollback refused: physical observation snapshots exist.');
        }
        Schema::table('stock_movements', function (Blueprint $table): void {
            $table->dropForeign('stock_movements_site_location_foreign');
            $table->dropIndex('stock_movements_site_location_foreign');
            $table->dropForeign('stock_movements_location_type_foreign');
            $table->dropIndex('stock_movements_location_type_foreign');
            $table->dropColumn(['site_location_id', 'location_type']);
        });
        Schema::table('stock_movements', fn (Blueprint $table) => $table->foreign(['site_id', 'location_id'], 'stock_movements_site_location_foreign')->references(['site_id', 'id'])->on('stock_locations')->restrictOnDelete()->restrictOnUpdate());
        DB::statement('ALTER TABLE stock_locations DROP CHECK stock_locations_type_check');
        Schema::table('stock_locations', function (Blueprint $table): void {
            $table->dropForeign('stock_locations_transfer_foreign');
            $table->dropUnique('stock_locations_transfer_unique');
            $table->dropUnique('stock_locations_id_type_unique');
            $table->dropColumn('transfer_id');
        });
        DB::statement('ALTER TABLE stock_locations MODIFY site_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL');
        DB::statement("ALTER TABLE stock_locations ADD CONSTRAINT stock_locations_type_check CHECK (type = 'SITE')");
        Schema::table('shift_close_snapshots', fn (Blueprint $table) => $table->dropColumn('physical_lots'));
        foreach (['stock_count_physical_lots', 'transfer_discrepancy_links', 'transfer_transit_wastes', 'transfer_discrepancies', 'transfer_inspection_lines', 'transfer_inspections', 'transfer_receipt_allocations', 'transfer_receipt_lines', 'transfer_receipts', 'transfer_lines', 'transfers'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('stock_counts', fn (Blueprint $table) => $table->dropUnique('stock_counts_physical_scope_unique'));
        Schema::table('lots', fn (Blueprint $table) => $table->dropUnique('lots_transfer_product_unique'));
    }

    private function upgradeLocations(): void
    {
        Schema::table('stock_movements', function (Blueprint $table): void {
            $table->dropForeign('stock_movements_site_location_foreign');
            $table->dropIndex('stock_movements_site_location_foreign');
        });
        DB::statement('ALTER TABLE stock_locations DROP CHECK stock_locations_type_check');
        DB::statement('ALTER TABLE stock_locations MODIFY site_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL');
        Schema::table('stock_locations', function (Blueprint $table): void {
            $this->uuid($table, 'transfer_id')->nullable();
            $table->foreign('transfer_id', 'stock_locations_transfer_foreign')->references('id')->on('transfers')->restrictOnDelete()->restrictOnUpdate();
            $table->unique('transfer_id', 'stock_locations_transfer_unique');
            $table->unique(['id', 'type'], 'stock_locations_id_type_unique');
        });
        DB::statement("ALTER TABLE stock_locations ADD CONSTRAINT stock_locations_type_check CHECK ((type = 'SITE' AND site_id IS NOT NULL AND transfer_id IS NULL) OR (type = 'TRANSIT' AND site_id IS NULL AND transfer_id IS NOT NULL))");
        Schema::table('stock_movements', function (Blueprint $table): void {
            $this->ascii($table, 'location_type', 20)->default('SITE');
            $this->uuid($table, 'site_location_id')->nullable()->storedAs("CASE WHEN location_type = 'SITE' THEN location_id ELSE NULL END");
            $table->foreign(['location_id', 'location_type'], 'stock_movements_location_type_foreign')->references(['id', 'type'])->on('stock_locations')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['site_id', 'site_location_id'], 'stock_movements_site_location_foreign')->references(['site_id', 'id'])->on('stock_locations')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    private function identity(Blueprint $table): void
    {
        $this->uuid($table, 'id')->primary();
        $this->ascii($table, 'code', 60)->unique();
    }

    private function postedHeader(Blueprint $table, string $prefix): void
    {
        $this->identity($table);
        $this->uuid($table, 'transfer_id');
        $this->uuid($table, 'site_id');
        $this->uuid($table, 'shift_id');
        $this->uuid($table, 'business_period_id');
        $this->ascii($table, 'status', 16)->default('POSTED');
        $table->unsignedInteger('version')->default(1);
        $this->reference($table, 'created_by', 'users');
        $this->reference($table, 'posted_by', 'users');
        $table->dateTime('posted_at', 6);
        $this->fingerprint($table);
        $table->text('notes')->nullable();
        $this->timestamps($table);
        $table->unique(['id', 'transfer_id'], 'transfer_'.$prefix.'_parent_unique');
        $table->foreign(['transfer_id', 'site_id'], 'transfer_'.$prefix.'_destination_foreign')->references(['id', 'destination_site_id'])->on('transfers')->restrictOnDelete()->restrictOnUpdate();
        $table->foreign(['site_id', 'shift_id', 'business_period_id'], 'transfer_'.$prefix.'_shift_foreign')->references(['site_id', 'id', 'business_period_id'])->on('shifts')->restrictOnDelete()->restrictOnUpdate();
    }

    private function sourceLine(Blueprint $table, string $prefix): void
    {
        $this->uuid($table, 'id')->primary();
        foreach (['transfer_id', 'transfer_line_id', 'lot_id', 'product_id'] as $column) {
            $this->uuid($table, $column);
        }
        $table->unsignedInteger('line_no')->default(1);
        $table->foreign(['transfer_id', 'transfer_line_id', 'lot_id', 'product_id'], 'transfer_'.$prefix.'_origin_foreign')->references(['transfer_id', 'id', 'lot_id', 'product_id'])->on('transfer_lines')->restrictOnDelete()->restrictOnUpdate();
    }

    private function fingerprint(Blueprint $table): void
    {
        $this->ascii($table, 'source_fingerprint', 64);
    }

    private function timestamps(Blueprint $table): void
    {
        $table->dateTime('created_at', 6)->nullable();
        $table->dateTime('updated_at', 6)->nullable();
    }

    private function uuid(Blueprint $table, string $column): ColumnDefinition
    {
        return $table->char($column, 36)->charset('ascii')->collation('ascii_bin');
    }

    private function ascii(Blueprint $table, string $column, int $length): ColumnDefinition
    {
        return $table->string($column, $length)->charset('ascii')->collation('ascii_bin');
    }

    private function reference(Blueprint $table, string $column, string $parent, bool $nullable = false): void
    {
        $this->uuid($table, $column)->nullable($nullable);
        $table->foreign($column)->references('id')->on($parent)->restrictOnDelete()->restrictOnUpdate();
    }
};
