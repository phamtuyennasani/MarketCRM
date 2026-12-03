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
        // The immutable adjustment line remains the correction's original bucket.
        // Its primary ID already makes this additional referenced tuple unique.
        Schema::table('inventory_adjustment_lines', function (Blueprint $table): void {
            $table->unique(['id', 'site_id', 'lot_id', 'product_id', 'condition'], 'adjustment_lines_compensation_scope_unique');
        });

        Schema::create('transfer_compensations', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            $this->ascii($table, 'code', 64);
            $this->ascii($table, 'mode', 24);
            foreach (['transfer_id', 'transfer_line_id', 'discrepancy_id', 'lot_id', 'product_id', 'source_site_id', 'destination_site_id', 'site_id'] as $column) {
                $this->uuid($table, $column);
            }
            $this->uuid($table, 'correction_of_line_id')->nullable();
            $table->decimal('qty', 18, 3);
            $this->ascii($table, 'receipt_condition', 16);
            $table->unsignedInteger('plan_version')->default(1);
            $table->unsignedInteger('version')->default(1);
            $this->ascii($table, 'status', 16)->default('WAITING');
            $table->json('wait_reasons')->default(DB::raw('(JSON_ARRAY())'));
            $this->user($table, 'created_by');
            $table->text('reason');
            $this->user($table, 'applied_by', true);
            $table->dateTime('applied_at', 6)->nullable();
            $table->json('posting_snapshot')->nullable();
            $this->user($table, 'cancelled_by', true);
            $table->dateTime('cancelled_at', 6)->nullable();
            $table->text('cancellation_reason')->nullable();
            $this->ascii($table, 'discrepancy_type', 8)->storedAs("'EXCESS'");
            $this->ascii($table, 'correction_condition', 16)->storedAs("'SELLABLE'");
            $table->timestamps(6);
            $table->unique(['transfer_line_id', 'code'], 'compensations_code_unique');
            $table->unique(['id', 'transfer_id'], 'compensations_transfer_unique');
            $table->unique(['id', 'source_site_id'], 'compensations_source_unique');
            $table->unique(['id', 'destination_site_id'], 'compensations_destination_unique');
            $table->unique(['id', 'transfer_id', 'source_site_id'], 'compensations_dispatch_scope_unique');
            $table->unique(['id', 'transfer_id', 'destination_site_id'], 'compensations_receipt_scope_unique');
            $table->unique(['id', 'qty'], 'compensations_quantity_unique');
            $table->unique(['id', 'receipt_condition'], 'compensations_condition_unique');
            $table->unique(['id', 'mode'], 'compensations_mode_unique');
            $table->foreign(['transfer_id', 'source_site_id', 'destination_site_id'], 'compensations_endpoints_foreign')->references(['id', 'source_site_id', 'destination_site_id'])->on('transfers')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['transfer_id', 'transfer_line_id', 'lot_id', 'product_id'], 'compensations_line_foreign')->references(['transfer_id', 'id', 'lot_id', 'product_id'])->on('transfer_lines')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['discrepancy_id', 'transfer_id', 'transfer_line_id', 'lot_id', 'product_id', 'discrepancy_type'], 'compensations_discrepancy_foreign')->references(['id', 'transfer_id', 'transfer_line_id', 'lot_id', 'product_id', 'type'])->on('transfer_discrepancies')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['correction_of_line_id', 'source_site_id', 'lot_id', 'product_id', 'correction_condition'], 'compensations_correction_foreign')->references(['id', 'site_id', 'lot_id', 'product_id', 'condition'])->on('inventory_adjustment_lines')->restrictOnDelete()->restrictOnUpdate();
            $table->index(['source_site_id', 'status', 'id'], 'compensations_source_status_index');
            $table->index(['destination_site_id', 'status', 'id'], 'compensations_destination_status_index');
        });
        DB::statement("ALTER TABLE transfer_compensations ADD CONSTRAINT compensations_scope_check CHECK (source_site_id <> destination_site_id AND site_id IN (source_site_id,destination_site_id) AND CHAR_LENGTH(TRIM(code)) > 0 AND CHAR_LENGTH(TRIM(reason)) > 0), ADD CONSTRAINT compensations_values_check CHECK (qty > 0 AND receipt_condition IN ('SELLABLE','HOLD') AND plan_version >= 1 AND version >= 1 AND JSON_TYPE(wait_reasons) = 'ARRAY'), ADD CONSTRAINT compensations_mode_check CHECK ((mode = 'AVAILABLE_STOCK' AND correction_of_line_id IS NULL) OR (mode = 'COUNT_CORRECTION' AND correction_of_line_id IS NOT NULL)), ADD CONSTRAINT compensations_posting_check CHECK ((status IN ('WAITING','CANCELLED') AND applied_by IS NULL AND applied_at IS NULL AND posting_snapshot IS NULL) OR (status IN ('POSTING','POSTED') AND applied_by IS NOT NULL AND applied_at IS NOT NULL AND posting_snapshot IS NOT NULL AND JSON_TYPE(posting_snapshot) = 'OBJECT'))");
        DB::statement("ALTER TABLE transfer_compensations ADD CONSTRAINT compensations_cancellation_check CHECK ((status = 'CANCELLED' AND cancelled_by IS NOT NULL AND cancelled_at IS NOT NULL AND cancellation_reason IS NOT NULL AND CHAR_LENGTH(TRIM(cancellation_reason)) > 0) OR (status <> 'CANCELLED' AND cancelled_by IS NULL AND cancelled_at IS NULL AND cancellation_reason IS NULL))");

        Schema::create('transfer_compensation_confirmations', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            $this->uuid($table, 'compensation_id');
            $this->ascii($table, 'endpoint', 16);
            $this->uuid($table, 'site_id');
            $table->unsignedInteger('plan_version');
            $table->unsignedInteger('sequence');
            $this->ascii($table, 'basis_fingerprint', 64);
            $this->user($table, 'confirmed_by');
            $table->dateTime('confirmed_at', 6);
            $table->text('proof_note');
            $this->uuid($table, 'source_site_id')->nullable()->storedAs("CASE WHEN endpoint = 'SOURCE' THEN site_id ELSE NULL END");
            $this->uuid($table, 'destination_site_id')->nullable()->storedAs("CASE WHEN endpoint = 'DESTINATION' THEN site_id ELSE NULL END");
            $table->timestamps(6);
            $table->unique(['compensation_id', 'endpoint', 'sequence'], 'comp_confirmations_sequence_unique');
            $table->unique(['id', 'compensation_id', 'endpoint'], 'comp_confirmations_endpoint_unique');
            $table->unique(['id', 'compensation_id', 'endpoint', 'confirmed_by'], 'comp_confirmations_actor_unique');
            $table->foreign('compensation_id', 'comp_confirmations_header_foreign')->references('id')->on('transfer_compensations')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['compensation_id', 'source_site_id'], 'comp_confirmations_source_foreign')->references(['id', 'source_site_id'])->on('transfer_compensations')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['compensation_id', 'destination_site_id'], 'comp_confirmations_destination_foreign')->references(['id', 'destination_site_id'])->on('transfer_compensations')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement("ALTER TABLE transfer_compensation_confirmations ADD CONSTRAINT comp_confirmations_values_check CHECK (endpoint IN ('SOURCE','DESTINATION') AND plan_version >= 1 AND sequence >= 1 AND basis_fingerprint REGEXP '^[a-f0-9]{64}$' AND CHAR_LENGTH(TRIM(proof_note)) > 0)");

        Schema::create('transfer_compensation_postings', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            $this->ascii($table, 'code', 80)->unique('comp_postings_code_unique');
            $this->uuid($table, 'compensation_id');
            $this->uuid($table, 'transfer_id');
            $this->ascii($table, 'stage', 32);
            $this->ascii($table, 'status', 16)->default('POSTING');
            $table->unsignedInteger('version')->default(1);
            foreach (['source_confirmation_id', 'destination_confirmation_id', 'site_id', 'shift_id', 'business_period_id'] as $column) {
                $this->uuid($table, $column);
            }
            $table->decimal('qty', 18, 3);
            $this->ascii($table, 'condition', 16);
            $this->user($table, 'created_by');
            $this->user($table, 'posted_by');
            $table->dateTime('posted_at', 6);
            $this->ascii($table, 'source_endpoint', 16)->storedAs("'SOURCE'");
            $this->ascii($table, 'destination_endpoint', 16)->storedAs("'DESTINATION'");
            $this->uuid($table, 'source_site_id')->nullable()->storedAs("CASE WHEN stage IN ('COUNT_CORRECTION','SUPPLEMENT_DISPATCH') THEN site_id ELSE NULL END");
            $this->uuid($table, 'destination_site_id')->nullable()->storedAs("CASE WHEN stage = 'SUPPLEMENT_RECEIPT' THEN site_id ELSE NULL END");
            $this->ascii($table, 'receipt_condition', 16)->nullable()->storedAs("CASE WHEN stage = 'SUPPLEMENT_RECEIPT' THEN `condition` ELSE NULL END");
            $this->ascii($table, 'required_mode', 24)->nullable()->storedAs("CASE WHEN stage = 'COUNT_CORRECTION' THEN 'COUNT_CORRECTION' ELSE NULL END");
            $this->uuid($table, 'posting_confirmation_id')->storedAs("CASE WHEN stage = 'SUPPLEMENT_RECEIPT' THEN destination_confirmation_id ELSE source_confirmation_id END");
            $this->ascii($table, 'posting_endpoint', 16)->storedAs("CASE WHEN stage = 'SUPPLEMENT_RECEIPT' THEN 'DESTINATION' ELSE 'SOURCE' END");
            $table->timestamps(6);
            $table->unique(['compensation_id', 'stage'], 'comp_postings_stage_unique');
            $table->foreign(['compensation_id', 'transfer_id'], 'comp_postings_transfer_foreign')->references(['id', 'transfer_id'])->on('transfer_compensations')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['compensation_id', 'transfer_id', 'source_site_id'], 'comp_postings_source_foreign')->references(['id', 'transfer_id', 'source_site_id'])->on('transfer_compensations')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['compensation_id', 'transfer_id', 'destination_site_id'], 'comp_postings_destination_foreign')->references(['id', 'transfer_id', 'destination_site_id'])->on('transfer_compensations')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['compensation_id', 'qty'], 'comp_postings_quantity_foreign')->references(['id', 'qty'])->on('transfer_compensations')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['compensation_id', 'receipt_condition'], 'comp_postings_condition_foreign')->references(['id', 'receipt_condition'])->on('transfer_compensations')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['compensation_id', 'required_mode'], 'comp_postings_mode_foreign')->references(['id', 'mode'])->on('transfer_compensations')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['source_confirmation_id', 'compensation_id', 'source_endpoint'], 'comp_postings_source_confirmation_foreign')->references(['id', 'compensation_id', 'endpoint'])->on('transfer_compensation_confirmations')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['destination_confirmation_id', 'compensation_id', 'destination_endpoint'], 'comp_postings_destination_confirmation_foreign')->references(['id', 'compensation_id', 'endpoint'])->on('transfer_compensation_confirmations')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['posting_confirmation_id', 'compensation_id', 'posting_endpoint', 'posted_by'], 'comp_postings_actor_foreign')->references(['id', 'compensation_id', 'endpoint', 'confirmed_by'])->on('transfer_compensation_confirmations')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['site_id', 'shift_id', 'business_period_id'], 'comp_postings_shift_foreign')->references(['site_id', 'id', 'business_period_id'])->on('shifts')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement("ALTER TABLE transfer_compensation_postings ADD CONSTRAINT comp_postings_values_check CHECK (qty > 0 AND stage IN ('COUNT_CORRECTION','SUPPLEMENT_DISPATCH','SUPPLEMENT_RECEIPT') AND status IN ('POSTING','POSTED') AND version = 1 AND CHAR_LENGTH(TRIM(code)) > 0 AND `condition` IN ('SELLABLE','HOLD')), ADD CONSTRAINT comp_postings_condition_check CHECK (stage = 'SUPPLEMENT_RECEIPT' OR `condition` = 'SELLABLE')");

        DB::statement('ALTER TABLE transfer_discrepancy_links DROP CHECK transfer_links_values_check');
        DB::statement("ALTER TABLE transfer_discrepancy_links ADD CONSTRAINT transfer_links_values_check CHECK (type IN ('RECEIVE_ADDITIONAL','TRANSIT_WASTE','RETURN_TO_SOURCE','COMPENSATION_RECEIPT') AND qty > 0)");
    }

    public function down(): void
    {
        foreach (['transfer_compensations', 'transfer_compensation_confirmations', 'transfer_compensation_postings'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException('B10 compensation rollback refused: reconciliation history exists. Use a reviewed forward migration or restore; no history was deleted.');
            }
        }
        if (DB::table('transfer_discrepancy_links')->where('type', 'COMPENSATION_RECEIPT')->exists()
            || DB::table('stock_events')->where('source_document_type', 'TRANSFER_COMPENSATION_POSTING')
                ->orWhereIn('type', ['COUNT_COMPENSATION', 'TRANSFER_ADDITIONAL_DISPATCH', 'TRANSFER_ADDITIONAL_RECEIPT'])->exists()) {
            throw new RuntimeException('B10 compensation rollback refused: linked stock history exists.');
        }
        DB::statement('ALTER TABLE transfer_discrepancy_links DROP CHECK transfer_links_values_check');
        DB::statement("ALTER TABLE transfer_discrepancy_links ADD CONSTRAINT transfer_links_values_check CHECK (type IN ('RECEIVE_ADDITIONAL','TRANSIT_WASTE','RETURN_TO_SOURCE') AND qty > 0)");
        foreach (['transfer_compensation_postings', 'transfer_compensation_confirmations', 'transfer_compensations'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('inventory_adjustment_lines', fn (Blueprint $table) => $table->dropUnique('adjustment_lines_compensation_scope_unique'));
    }

    private function uuid(Blueprint $table, string $column): ColumnDefinition
    {
        return $table->char($column, 36)->charset('ascii')->collation('ascii_bin');
    }

    private function ascii(Blueprint $table, string $column, int $length): ColumnDefinition
    {
        return $table->string($column, $length)->charset('ascii')->collation('ascii_bin');
    }

    private function user(Blueprint $table, string $column, bool $nullable = false): void
    {
        $this->uuid($table, $column)->nullable($nullable);
        $table->foreign($column)->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
    }
};
