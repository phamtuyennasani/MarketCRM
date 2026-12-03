<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Reporting;

use App\Support\Backup\DatabaseSnapshot;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;

final class SchemaTest extends SchemaTestCase
{
    public function test_native_allowlist_matches_core_or_full_without_widening_the_kind_column(): void
    {
        $full = config('crm.schema_profile') === 'full';
        $column = DB::selectOne("SELECT CHARACTER_MAXIMUM_LENGTH AS length, CHARACTER_SET_NAME AS charset_name, COLLATION_NAME AS collation_name FROM information_schema.columns WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='report_exports' AND COLUMN_NAME='kind'");
        $this->assertSame(16, (int) $column->length);
        $this->assertSame('ascii', $column->charset_name);
        $this->assertSame('ascii_bin', $column->collation_name);
        foreach (self::LEGACY as $kind) {
            $this->assertSame($kind, $this->artifact($kind)->fresh()->kind);
        }
        foreach (self::FINANCIAL as $kind) {
            $this->assertLessThanOrEqual(16, strlen($kind));
            if ($full) {
                $this->assertSame($kind, $this->artifact($kind)->fresh()->kind);
            } else {
                $this->reject(fn () => $this->artifact($kind), 3819);
            }
        }
        $this->reject(fn () => $this->artifact('payments'), 3819);
        $this->reject(fn () => $this->artifact('pay_unknown'), 3819);
        $this->reject(fn () => $this->artifact('PAY_CASH'), 3819);
        $this->assertSame($full ? 12 : 6, DB::table('report_exports')->count());
        $this->assertSame($full ? 29 : 23, DB::table('migrations')->count());
        $this->assertSame($full ? 1 : 0, DB::table('migrations')->where('migration', self::M12)->count());
        $checks = DB::select("SELECT ENFORCED AS enforced FROM information_schema.table_constraints WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='report_exports' AND CONSTRAINT_TYPE='CHECK'");
        $this->assertCount(2, $checks);
        foreach ($checks as $check) {
            $this->assertSame('YES', $check->enforced);
        }
        $integrity = (new DatabaseSnapshot)->integrity(DB::connection()->getPdo());
        $this->assertSame(0, $integrity['orphans']);
        $this->assertSame(0, $integrity['check_violations']);
    }

    /** @return array<string,array{array<string,mixed>}> */
    public static function invalidArtifacts(): array
    {
        return [
            'unfinished' => [['status' => 'PENDING']], 'revision' => [['version' => 2]],
            'empty bytes' => [['size' => 0]], 'byte mismatch' => [['size' => 1]],
            'empty scope' => [['scope_site_ids' => []]], 'scope object' => [['scope_site_ids' => ['site' => 'untrusted']]],
            'requirements object' => [['permission_requirements' => ['permission' => 'reports.view']]],
            'filters array' => [['filters' => []]], 'cost versions object' => [['cost_versions' => ['id' => 'untrusted']]],
            'source array' => [['source_manifest' => []]], 'snapshot array' => [['result_snapshot' => []]],
            'bad hash' => [['sha256' => 'bad']], 'public disk' => [['disk' => 'public']],
            'path traversal' => [['storage_path' => '../untrusted.csv']], 'wrong mime' => [['mime_type' => 'text/html']],
        ];
    }

    /** @param array<string,mixed> $changes */
    #[DataProvider('invalidArtifacts')]
    public function test_every_existing_values_and_file_guard_remains_native(array $changes): void
    {
        $this->reject(fn () => $this->artifact(config('crm.schema_profile') === 'full' ? 'pay_cash' : 'stock', $changes), 3819);
        $this->assertSame(0, DB::table('report_exports')->count());
    }

    public function test_creator_and_site_keep_native_foreign_keys(): void
    {
        foreach (['created_by', 'site_id'] as $field) {
            $this->reject(fn () => $this->artifact('stock', [$field => (string) Str::uuid()]), 1452);
        }
        $this->assertSame(0, DB::table('report_exports')->count());
    }

    public function test_rejected_atomic_check_replacement_preserves_original_check_and_rows(): void
    {
        $this->artifact('stock');
        $before = $this->checks();
        $rows = $this->artifactRows();
        $this->ddl(fn () => $this->reject(fn () => DB::statement('ALTER TABLE report_exports DROP CHECK report_exports_values_check, ADD CONSTRAINT report_exports_values_check CHECK (size=0)'), 3819));
        $this->assertSame($before, $this->checks());
        $this->assertSame($rows, $this->artifactRows());
        $this->reject(fn () => $this->artifact('payments'), 3819);
    }
}
