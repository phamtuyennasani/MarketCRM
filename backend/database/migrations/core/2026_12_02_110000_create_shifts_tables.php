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
        Schema::create('calendar_locks', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
        });
        DB::statement('ALTER TABLE calendar_locks ADD CONSTRAINT calendar_locks_singleton_check CHECK (id = 1)');
        DB::table('calendar_locks')->insert(['id' => 1]);

        Schema::create('business_periods', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            $table->string('code', 50)->charset('ascii')->collation('ascii_bin')->unique();
            $table->string('label', 100);
            $table->date('start_date');
            $table->date('end_date');
            $table->string('timezone', 64)->charset('ascii')->collation('ascii_bin');
            $table->string('status', 20)->charset('ascii')->collation('ascii_bin')->default('DRAFT');
            $table->unsignedInteger('version')->default(1);
            $this->user($table, 'created_by');
            $this->user($table, 'activated_by', true);
            $this->user($table, 'closed_by', true);
            $table->dateTime('activated_at', 6)->nullable();
            $table->dateTime('closed_at', 6)->nullable();
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();
            $table->unsignedTinyInteger('active_slot')->nullable()->storedAs("CASE WHEN status = 'ACTIVE' THEN 1 ELSE NULL END")->unique();
            $table->date('live_start_date')->nullable()->storedAs("CASE WHEN status <> 'CANCELLED' THEN start_date ELSE NULL END")->unique();
        });
        DB::statement("ALTER TABLE business_periods ADD CONSTRAINT business_periods_status_check CHECK (status IN ('DRAFT','ACTIVE','CLOSING','CLOSED','CANCELLED')), ADD CONSTRAINT business_periods_dates_check CHECK (end_date = DATE_ADD(start_date, INTERVAL 1 DAY)), ADD CONSTRAINT business_periods_version_check CHECK (version >= 1)");

        Schema::create('business_period_sites', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            $this->reference($table, 'business_period_id', 'business_periods');
            $this->reference($table, 'site_id', 'sites');
            $table->string('participation_status', 20)->charset('ascii')->collation('ascii_bin')->default('PARTICIPATING');
            $table->string('skip_reason', 500)->nullable();
            $this->user($table, 'skipped_by', true);
            $table->dateTime('skipped_at', 6)->nullable();
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();
            $table->unique(['business_period_id', 'site_id'], 'business_period_sites_period_site_unique');
        });
        DB::statement("ALTER TABLE business_period_sites ADD CONSTRAINT business_period_sites_status_check CHECK (participation_status IN ('NOT_OPERATING','PARTICIPATING','SKIPPED')), ADD CONSTRAINT business_period_sites_skip_check CHECK ((participation_status = 'SKIPPED' AND skip_reason IS NOT NULL AND CHAR_LENGTH(TRIM(skip_reason)) > 0 AND skipped_by IS NOT NULL AND skipped_at IS NOT NULL) OR (participation_status <> 'SKIPPED' AND skip_reason IS NULL AND skipped_by IS NULL AND skipped_at IS NULL))");

        Schema::create('shifts', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            $this->reference($table, 'site_id', 'sites');
            $this->reference($table, 'business_period_id', 'business_periods');
            $table->string('operating_mode', 24)->charset('ascii')->collation('ascii_bin')->default('STOCK_ONLY');
            $table->string('status', 20)->charset('ascii')->collation('ascii_bin')->default('OPEN');
            $this->user($table, 'responsible_user_id');
            $this->user($table, 'opened_by');
            $this->user($table, 'closed_by', true);
            $table->dateTime('opened_at', 6);
            $table->dateTime('closed_at', 6)->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();
            $this->uuid($table, 'active_site_id')->nullable()->storedAs("CASE WHEN status IN ('OPEN','COUNTING') THEN site_id ELSE NULL END")->unique();
            $table->unique(['site_id', 'business_period_id'], 'shifts_site_period_unique');
            $table->unique(['site_id', 'id'], 'shifts_site_id_unique');
            $table->unique(['site_id', 'id', 'business_period_id'], 'shifts_site_id_period_unique');
            $table->foreign(['business_period_id', 'site_id'], 'shifts_period_site_foreign')->references(['business_period_id', 'site_id'])->on('business_period_sites')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement("ALTER TABLE shifts ADD CONSTRAINT shifts_status_check CHECK (status IN ('OPEN','COUNTING','CLOSED')), ADD CONSTRAINT shifts_mode_check CHECK (operating_mode IN ('STOCK_ONLY','STOCK_AND_CASH')), ADD CONSTRAINT shifts_version_check CHECK (version >= 1), ADD CONSTRAINT shifts_closed_check CHECK ((status = 'CLOSED' AND closed_at IS NOT NULL AND closed_by IS NOT NULL AND closed_at >= opened_at) OR (status <> 'CLOSED' AND closed_at IS NULL AND closed_by IS NULL))");
    }

    public function down(): void
    {
        foreach (['shifts', 'business_period_sites', 'business_periods', 'calendar_locks'] as $table) {
            Schema::dropIfExists($table);
        }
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

    private function user(Blueprint $table, string $column, bool $nullable = false): void
    {
        $this->reference($table, $column, 'users', $nullable);
    }
};
