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
        Schema::create('transfer_resolutions', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            $this->ascii($table, 'code', 64);
            $this->ascii($table, 'type', 32)->default('RETURN_TO_SOURCE');
            foreach (['transfer_id', 'transfer_line_id', 'discrepancy_id', 'lot_id', 'product_id', 'source_site_id', 'destination_site_id', 'site_id', 'shift_id', 'business_period_id'] as $column) {
                $this->uuid($table, $column);
            }
            foreach (['qty', 'received_qty', 'reserved_qty', 'released_qty'] as $column) {
                $table->decimal($column, 18, 3)->default('0.000');
            }
            $this->ascii($table, 'status', 32)->default('PENDING_RECEIPT');
            $table->unsignedInteger('version')->default(1);
            $this->user($table, 'created_by');
            $table->string('handed_over_by', 255);
            $table->text('reason');
            $this->ascii($table, 'discrepancy_type', 8)->storedAs("'SHORT'");
            $table->timestamps(6);
            $table->unique(['transfer_line_id', 'code'], 'transfer_resolutions_code_unique');
            $table->unique(['id', 'transfer_id', 'source_site_id'], 'transfer_resolutions_receipt_scope_unique');
            $table->unique(['id', 'source_site_id'], 'transfer_resolutions_source_unique');
            $table->unique(['id', 'destination_site_id'], 'transfer_resolutions_destination_unique');
            $table->foreign(['transfer_id', 'source_site_id', 'destination_site_id'], 'transfer_resolutions_endpoints_foreign')->references(['id', 'source_site_id', 'destination_site_id'])->on('transfers')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['transfer_id', 'transfer_line_id', 'lot_id', 'product_id'], 'transfer_resolutions_line_foreign')->references(['transfer_id', 'id', 'lot_id', 'product_id'])->on('transfer_lines')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['discrepancy_id', 'transfer_id', 'transfer_line_id', 'lot_id', 'product_id', 'discrepancy_type'], 'transfer_resolutions_discrepancy_foreign')->references(['id', 'transfer_id', 'transfer_line_id', 'lot_id', 'product_id', 'type'])->on('transfer_discrepancies')->restrictOnDelete()->restrictOnUpdate();
            $this->shift($table, 'transfer_resolutions_shift_foreign');
            $table->index(['source_site_id', 'status', 'id'], 'transfer_resolutions_source_status_index');
            $table->index(['destination_site_id', 'status', 'id'], 'transfer_resolutions_destination_status_index');
        });
        DB::statement("ALTER TABLE transfer_resolutions ADD CONSTRAINT transfer_resolutions_scope_check CHECK (type = 'RETURN_TO_SOURCE' AND source_site_id <> destination_site_id AND site_id = destination_site_id AND version >= 1 AND CHAR_LENGTH(TRIM(code)) > 0 AND CHAR_LENGTH(TRIM(handed_over_by)) > 0 AND CHAR_LENGTH(TRIM(reason)) > 0), ADD CONSTRAINT transfer_resolutions_quantity_check CHECK (qty > 0 AND received_qty >= 0 AND reserved_qty >= 0 AND released_qty >= 0 AND qty = received_qty + reserved_qty + released_qty), ADD CONSTRAINT transfer_resolutions_status_check CHECK ((status = 'PENDING_RECEIPT' AND received_qty = 0 AND reserved_qty = qty AND released_qty = 0) OR (status = 'PARTIALLY_RECEIVED' AND received_qty > 0 AND reserved_qty > 0 AND released_qty = 0) OR (status = 'RECEIVED' AND received_qty = qty AND reserved_qty = 0 AND released_qty = 0) OR (status = 'CANCELLED' AND received_qty = 0 AND reserved_qty = 0 AND released_qty = qty) OR (status = 'CLOSED_WITH_REMAINDER' AND received_qty > 0 AND reserved_qty = 0 AND released_qty > 0))");

        Schema::create('transfer_return_receipts', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            $this->ascii($table, 'code', 80)->unique('transfer_return_receipts_code_unique');
            foreach (['resolution_id', 'transfer_id', 'site_id', 'shift_id', 'business_period_id'] as $column) {
                $this->uuid($table, $column);
            }
            $this->ascii($table, 'receipt_ref', 128);
            $table->decimal('qty', 18, 3);
            $this->ascii($table, 'condition', 16);
            $this->ascii($table, 'source_fingerprint', 64);
            $this->ascii($table, 'status', 16)->default('POSTING');
            $table->unsignedInteger('version')->default(1);
            $this->user($table, 'created_by');
            $this->user($table, 'posted_by');
            $table->dateTime('posted_at', 6);
            $table->text('notes')->nullable();
            $table->timestamps(6);
            $table->unique(['resolution_id', 'receipt_ref'], 'transfer_return_receipts_ref_unique');
            $table->foreign(['resolution_id', 'transfer_id', 'site_id'], 'transfer_return_receipts_resolution_foreign')->references(['id', 'transfer_id', 'source_site_id'])->on('transfer_resolutions')->restrictOnDelete()->restrictOnUpdate();
            $this->shift($table, 'transfer_return_receipts_shift_foreign');
        });
        DB::statement("ALTER TABLE transfer_return_receipts ADD CONSTRAINT transfer_return_receipts_values_check CHECK (qty > 0 AND `condition` IN ('SELLABLE','HOLD') AND status IN ('POSTING','POSTED') AND version = 1 AND CHAR_LENGTH(TRIM(code)) > 0 AND CHAR_LENGTH(receipt_ref) > 0 AND source_fingerprint REGEXP '^[a-f0-9]{64}$')");

        Schema::create('transfer_return_confirmations', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            foreach (['resolution_id', 'site_id', 'shift_id', 'business_period_id'] as $column) {
                $this->uuid($table, $column);
            }
            $this->ascii($table, 'source_fingerprint', 64);
            $table->unsignedInteger('resolution_version');
            $table->unsignedInteger('shift_version');
            $table->decimal('received_qty', 18, 3);
            $table->decimal('reserved_qty', 18, 3);
            $this->user($table, 'confirmed_by');
            $table->text('proof_note');
            $table->dateTime('confirmed_at', 6);
            $table->timestamps(6);
            $table->unique(['id', 'resolution_id'], 'transfer_return_confirmations_identity_unique');
            $table->foreign(['resolution_id', 'site_id'], 'transfer_return_confirmations_source_foreign')->references(['id', 'source_site_id'])->on('transfer_resolutions')->restrictOnDelete()->restrictOnUpdate();
            $this->shift($table, 'transfer_return_confirmations_shift_foreign');
        });
        DB::statement("ALTER TABLE transfer_return_confirmations ADD CONSTRAINT transfer_return_confirmations_values_check CHECK (resolution_version >= 1 AND shift_version >= 1 AND received_qty >= 0 AND reserved_qty > 0 AND source_fingerprint REGEXP '^[a-f0-9]{64}$' AND CHAR_LENGTH(TRIM(proof_note)) > 0)");

        Schema::create('transfer_return_closures', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            $this->uuid($table, 'resolution_id')->unique('transfer_return_closures_resolution_unique');
            $this->uuid($table, 'confirmation_id')->unique('transfer_return_closures_confirmation_unique');
            foreach (['site_id', 'shift_id', 'business_period_id'] as $column) {
                $this->uuid($table, $column);
            }
            $table->decimal('qty', 18, 3);
            $table->text('reason');
            $this->user($table, 'closed_by');
            $table->dateTime('closed_at', 6);
            $table->timestamps(6);
            $table->foreign(['confirmation_id', 'resolution_id'], 'transfer_return_closures_confirmation_foreign')->references(['id', 'resolution_id'])->on('transfer_return_confirmations')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['resolution_id', 'site_id'], 'transfer_return_closures_destination_foreign')->references(['id', 'destination_site_id'])->on('transfer_resolutions')->restrictOnDelete()->restrictOnUpdate();
            $this->shift($table, 'transfer_return_closures_shift_foreign');
        });
        DB::statement('ALTER TABLE transfer_return_closures ADD CONSTRAINT transfer_return_closures_values_check CHECK (qty > 0 AND CHAR_LENGTH(TRIM(reason)) > 0)');

        DB::statement('ALTER TABLE transfer_discrepancy_links DROP CHECK transfer_links_values_check');
        DB::statement("ALTER TABLE transfer_discrepancy_links ADD CONSTRAINT transfer_links_values_check CHECK (type IN ('RECEIVE_ADDITIONAL','TRANSIT_WASTE','RETURN_TO_SOURCE') AND qty > 0)");
    }

    public function down(): void
    {
        foreach (['transfer_resolutions', 'transfer_return_receipts', 'transfer_return_confirmations', 'transfer_return_closures'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException('B10 rollback refused: return-to-source history exists. Use a reviewed forward migration or restore; no history was deleted.');
            }
        }
        if (DB::table('transfer_discrepancy_links')->where('type', 'RETURN_TO_SOURCE')->exists()
            || DB::table('stock_events')->where('source_document_type', 'TRANSFER_RETURN_RECEIPT')->exists()) {
            throw new RuntimeException('B10 rollback refused: return-to-source ledger history exists.');
        }
        DB::statement('ALTER TABLE transfer_discrepancy_links DROP CHECK transfer_links_values_check');
        DB::statement("ALTER TABLE transfer_discrepancy_links ADD CONSTRAINT transfer_links_values_check CHECK (type IN ('RECEIVE_ADDITIONAL','TRANSIT_WASTE') AND qty > 0)");
        foreach (['transfer_return_closures', 'transfer_return_confirmations', 'transfer_return_receipts', 'transfer_resolutions'] as $table) {
            Schema::dropIfExists($table);
        }
    }

    private function uuid(Blueprint $table, string $column): ColumnDefinition
    {
        return $table->char($column, 36)->charset('ascii')->collation('ascii_bin');
    }

    private function ascii(Blueprint $table, string $column, int $length): ColumnDefinition
    {
        return $table->string($column, $length)->charset('ascii')->collation('ascii_bin');
    }

    private function user(Blueprint $table, string $column): void
    {
        $this->uuid($table, $column);
        $table->foreign($column)->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
    }

    private function shift(Blueprint $table, string $name): void
    {
        $table->foreign(['site_id', 'shift_id', 'business_period_id'], $name)->references(['site_id', 'id', 'business_period_id'])->on('shifts')->restrictOnDelete()->restrictOnUpdate();
    }
};
