<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_exports', function (Blueprint $table): void {
            $table->char('id', 36)->charset('ascii')->collation('ascii_bin')->primary();
            foreach (['created_by', 'site_id'] as $field) {
                $table->char($field, 36)->charset('ascii')->collation('ascii_bin');
            }
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('site_id')->references('id')->on('sites')->restrictOnDelete()->restrictOnUpdate();
            $table->string('kind', 16)->charset('ascii')->collation('ascii_bin');
            $table->string('status', 16)->charset('ascii')->collation('ascii_bin')->default('READY');
            $table->unsignedInteger('version')->default(1);
            $table->boolean('costs_included');
            foreach (['scope_site_ids', 'permission_requirements', 'filters', 'cost_versions', 'source_manifest', 'result_snapshot'] as $field) {
                $table->json($field);
            }
            foreach (['as_of', 'cost_as_of', 'data_as_of'] as $field) {
                $table->dateTime($field, 6);
            }
            $table->string('disk', 32)->charset('ascii')->collation('ascii_bin');
            $table->string('storage_path', 100)->charset('ascii')->collation('ascii_bin')->unique();
            $table->string('filename', 120)->charset('ascii')->collation('ascii_bin');
            $table->string('mime_type', 64)->charset('ascii')->collation('ascii_bin');
            $table->unsignedBigInteger('size');
            $table->string('sha256', 64)->charset('ascii')->collation('ascii_bin');
            $table->longText('csv_content');
            $table->timestamps(6);
            $table->index(['created_by', 'created_at', 'id']);
        });
        DB::statement("ALTER TABLE report_exports ADD CONSTRAINT report_exports_values_check CHECK (kind IN ('dashboard','sales','stock','costs','waste','transfers') AND status='READY' AND version=1 AND size>0 AND size=OCTET_LENGTH(csv_content) AND sha256 REGEXP '^[a-f0-9]{64}$' AND JSON_TYPE(scope_site_ids)='ARRAY' AND JSON_LENGTH(scope_site_ids)>0 AND JSON_TYPE(permission_requirements)='ARRAY' AND JSON_TYPE(filters)='OBJECT' AND JSON_TYPE(cost_versions)='ARRAY' AND JSON_TYPE(source_manifest)='OBJECT' AND JSON_TYPE(result_snapshot)='OBJECT'), ADD CONSTRAINT report_exports_file_check CHECK (disk='local' AND mime_type='text/csv; charset=UTF-8' AND storage_path=CONCAT('reports/',id,'.csv'))");
    }

    public function down(): void
    {
        if (Schema::hasTable('report_exports') && DB::table('report_exports')->exists()) {
            throw new RuntimeException('B11 export rollback refused: immutable report exports exist. Use a reviewed forward migration.');
        }
        Schema::dropIfExists('report_exports');
    }
};
