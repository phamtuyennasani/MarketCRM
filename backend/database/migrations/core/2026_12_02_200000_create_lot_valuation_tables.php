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
        Schema::table('lot_cost_versions', fn (Blueprint $table) => $table->unique(['lot_id', 'id', 'version', 'unit_cost', 'recorded_at'], 'lot_cost_versions_valuation_snapshot_unique'));
        Schema::create('lot_valuation_requests', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            $this->uuid($table, 'lot_id');
            $this->uuid($table, 'cost_version_id');
            $table->foreign(['lot_id', 'cost_version_id'], 'valuation_requests_cost_foreign')->references(['lot_id', 'id'])->on('lot_cost_versions')->restrictOnDelete()->restrictOnUpdate();
            $table->unique(['lot_id', 'cost_version_id'], 'valuation_requests_cost_unique');
            $table->unique(['id', 'lot_id', 'cost_version_id'], 'valuation_requests_scope_unique');
            $table->string('status', 20)->charset('ascii')->collation('ascii_bin')->default('PENDING');
            $table->unsignedInteger('attempts')->default(0);
            $table->dateTime('requested_at', 6);
            $table->dateTime('next_attempt_at', 6)->nullable();
            $this->uuid($table, 'lease_token')->nullable();
            $table->dateTime('lease_until', 6)->nullable();
            $table->string('last_error_code', 100)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->dateTime('completed_at', 6)->nullable();
            $table->timestamps(6);
            $table->index(['status', 'next_attempt_at', 'lease_until'], 'valuation_requests_recovery_index');
        });
        DB::statement("ALTER TABLE lot_valuation_requests ADD CONSTRAINT valuation_requests_state_check CHECK (status IN ('PENDING','RUNNING','COMPLETED','FAILED') AND ((status='RUNNING' AND lease_token IS NOT NULL AND lease_until IS NOT NULL AND completed_at IS NULL) OR (status<>'RUNNING' AND lease_token IS NULL AND lease_until IS NULL)) AND ((status='COMPLETED' AND completed_at IS NOT NULL) OR (status<>'COMPLETED' AND completed_at IS NULL)))");
        Schema::create('lot_valuation_runs', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            $this->uuid($table, 'request_id')->unique();
            $this->uuid($table, 'lot_id');
            $this->uuid($table, 'cost_version_id');
            $table->foreign(['request_id', 'lot_id', 'cost_version_id'], 'valuation_runs_request_foreign')->references(['id', 'lot_id', 'cost_version_id'])->on('lot_valuation_requests')->restrictOnDelete()->restrictOnUpdate();
            $table->unsignedInteger('cost_version_number');
            $table->decimal('unit_cost_snapshot', 18, 4);
            $table->dateTime('cost_recorded_at', 6);
            $table->foreign(['lot_id', 'cost_version_id', 'cost_version_number', 'unit_cost_snapshot', 'cost_recorded_at'], 'valuation_runs_cost_snapshot_foreign')
                ->references(['lot_id', 'id', 'version', 'unit_cost', 'recorded_at'])->on('lot_cost_versions')->restrictOnDelete()->restrictOnUpdate();
            $table->dateTime('data_as_of', 6);
            $table->char('source_fingerprint', 64)->charset('ascii')->collation('ascii_bin');
            $table->json('totals');
            $table->dateTime('completed_at', 6);
            $table->unique(['lot_id', 'cost_version_id', 'id'], 'valuation_runs_publication_unique');
            $table->unique(['id', 'lot_id'], 'valuation_runs_lot_unique');
            $table->unique(['id', 'lot_id', 'unit_cost_snapshot'], 'valuation_runs_price_unique');
            $table->timestamps(6);
        });
        DB::statement("ALTER TABLE lot_valuation_runs ADD CONSTRAINT valuation_runs_values_check CHECK (cost_version_number>=1 AND unit_cost_snapshot>=0 AND JSON_TYPE(totals)='OBJECT' AND source_fingerprint REGEXP '^[0-9a-f]{64}$')");
        Schema::table('stock_movements', fn (Blueprint $table) => $table->unique(['id', 'lot_id'], 'stock_movements_valuation_lot_unique'));
        Schema::create('lot_valuation_rows', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            $this->uuid($table, 'run_id');
            $this->uuid($table, 'lot_id');
            $table->foreign(['run_id', 'lot_id'], 'valuation_rows_run_foreign')->references(['id', 'lot_id'])->on('lot_valuation_runs')->restrictOnDelete()->restrictOnUpdate();
            $this->uuid($table, 'movement_id');
            $table->foreign(['movement_id', 'lot_id'], 'valuation_rows_movement_foreign')->references(['id', 'lot_id'])->on('stock_movements')->restrictOnDelete()->restrictOnUpdate();
            foreach (['event_id' => 'stock_events', 'site_id' => 'sites', 'location_id' => 'stock_locations'] as $column => $parent) {
                $this->uuid($table, $column);
                $table->foreign($column)->references('id')->on($parent)->restrictOnDelete()->restrictOnUpdate();
            }
            $table->string('location_type', 20)->charset('ascii')->collation('ascii_bin');
            $table->string('condition', 20)->charset('ascii')->collation('ascii_bin');
            $this->uuid($table, 'shift_id')->nullable();
            $this->uuid($table, 'business_period_id')->nullable();
            $table->foreign(['site_id', 'shift_id', 'business_period_id'], 'valuation_rows_shift_foreign')->references(['site_id', 'id', 'business_period_id'])->on('shifts')->restrictOnDelete()->restrictOnUpdate();
            $table->decimal('qty_delta', 18, 3);
            $table->decimal('exact_amount7', 38, 7);
            $table->decimal('unit_cost_snapshot', 18, 4);
            $table->foreign(['run_id', 'lot_id', 'unit_cost_snapshot'], 'valuation_rows_price_foreign')
                ->references(['id', 'lot_id', 'unit_cost_snapshot'])->on('lot_valuation_runs')->restrictOnDelete()->restrictOnUpdate();
            $table->string('event_type', 50)->charset('ascii')->collation('ascii_bin');
            $table->string('source_document_type', 80)->charset('ascii')->collation('ascii_bin');
            $this->uuid($table, 'source_document_id');
            $table->dateTime('posted_at', 6);
            $table->string('classification', 64)->charset('ascii')->collation('ascii_bin');
            $table->unique(['run_id', 'movement_id'], 'valuation_rows_source_unique');
            $table->timestamps(6);
        });
        DB::statement("ALTER TABLE lot_valuation_rows ADD CONSTRAINT valuation_rows_values_check CHECK (qty_delta<>0 AND unit_cost_snapshot>=0 AND exact_amount7=qty_delta*unit_cost_snapshot AND location_type IN ('SITE','TRANSIT') AND `condition` IN ('SELLABLE','HOLD') AND CHAR_LENGTH(classification)>0 AND ((event_type='OPENING' AND shift_id IS NULL AND business_period_id IS NULL) OR (event_type<>'OPENING' AND shift_id IS NOT NULL AND business_period_id IS NOT NULL)))");
        Schema::table('lots', function (Blueprint $table): void {
            $this->uuid($table, 'current_valuation_run_id')->nullable();
            $table->foreign(['id', 'current_cost_version_id', 'current_valuation_run_id'], 'lots_current_valuation_foreign')->references(['lot_id', 'cost_version_id', 'id'])->on('lot_valuation_runs')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement("ALTER TABLE lots ADD CONSTRAINT lots_valuation_status_check CHECK (current_valuation_run_id IS NULL OR cost_status='KNOWN')");
    }

    public function down(): void
    {
        foreach (['lot_valuation_rows', 'lot_valuation_runs', 'lot_valuation_requests'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException('Refuse downgrade with durable valuation data; restore the reviewed pre-migration backup instead.');
            }
        }
        DB::statement('ALTER TABLE lots DROP CHECK lots_valuation_status_check');
        Schema::table('lots', function (Blueprint $table): void {
            $table->dropForeign('lots_current_valuation_foreign');
            $table->dropColumn('current_valuation_run_id');
        });
        Schema::dropIfExists('lot_valuation_rows');
        Schema::dropIfExists('lot_valuation_runs');
        Schema::dropIfExists('lot_valuation_requests');
        Schema::table('stock_movements', fn (Blueprint $table) => $table->dropUnique('stock_movements_valuation_lot_unique'));
        Schema::table('lot_cost_versions', fn (Blueprint $table) => $table->dropUnique('lot_cost_versions_valuation_snapshot_unique'));
    }

    private function uuid(Blueprint $table, string $name): ColumnDefinition
    {
        return $table->char($name, 36)->charset('ascii')->collation('ascii_bin');
    }
};
