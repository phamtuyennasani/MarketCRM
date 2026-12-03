<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const LEGACY_KINDS = ['dashboard', 'sales', 'stock', 'costs', 'waste', 'transfers'];

    private const LEGACY_SQL = "'dashboard','sales','stock','costs','waste','transfers'";

    // Every conjunct after the kind allowlist is identical to the applied B11 migration.
    private const VALUES = "status='READY' AND version=1 AND size>0 AND size=OCTET_LENGTH(csv_content) AND sha256 REGEXP '^[a-f0-9]{64}$' AND JSON_TYPE(scope_site_ids)='ARRAY' AND JSON_LENGTH(scope_site_ids)>0 AND JSON_TYPE(permission_requirements)='ARRAY' AND JSON_TYPE(filters)='OBJECT' AND JSON_TYPE(cost_versions)='ARRAY' AND JSON_TYPE(source_manifest)='OBJECT' AND JSON_TYPE(result_snapshot)='OBJECT'";

    public function up(): void
    {
        $this->replaceKinds(self::LEGACY_SQL.",'pay_revenue','pay_collections','pay_receivables','pay_refunds','pay_cash','pay_handovers'");
    }

    public function down(): void
    {
        // Refuse before the first DDL; preserve financial CSV, metadata and provenance.
        if (DB::table('report_exports')->whereNotIn('kind', self::LEGACY_KINDS)->exists()) {
            throw new RuntimeException('M12 rollback refused: financial report exports exist. Preserve the artifacts and use a reviewed forward migration.');
        }
        $this->replaceKinds(self::LEGACY_SQL);
    }

    private function replaceKinds(string $kinds): void
    {
        // One native statement avoids an interval with no values CHECK installed.
        DB::statement('ALTER TABLE report_exports DROP CHECK report_exports_values_check, ADD CONSTRAINT report_exports_values_check CHECK (kind IN ('.$kinds.') AND '.self::VALUES.')');
    }
};
