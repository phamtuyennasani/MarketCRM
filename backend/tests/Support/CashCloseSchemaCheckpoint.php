<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Support\Database\TestDatabaseGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;

/** Remove only the empty dependent M11 schema while a test exercises an older physical checkpoint. */
final class CashCloseSchemaCheckpoint
{
    private const MIGRATION = '2026_12_03_040000_create_cash_close_tables';

    /** @return list<array<string,mixed>>|null */
    public static function removeEmpty(): ?array
    {
        if (! Schema::hasTable('cash_counts')) {
            return null;
        }
        self::guard();
        $records = [];
        foreach (DB::table('migrations')->where('migration', self::MIGRATION)->get() as $row) {
            $records[] = ['id' => $row->id, 'migration' => $row->migration, 'batch' => $row->batch];
        }
        // Production down itself rejects every M11 row before issuing any DDL.
        (require database_path('migrations/payments/'.self::MIGRATION.'.php'))->down();
        DB::table('migrations')->where('migration', self::MIGRATION)->delete();

        return $records;
    }

    /** @param list<array<string,mixed>>|null $records */
    public static function restore(?array $records): void
    {
        if ($records === null) {
            return;
        }
        self::guard();
        if (Schema::hasTable('cash_counts')) {
            throw new LogicException('M11 checkpoint restoration requires the dependent schema to be absent.');
        }
        (require database_path('migrations/payments/'.self::MIGRATION.'.php'))->up();
        if ($records !== []) {
            DB::table('migrations')->insert($records);
        }
    }

    private static function guard(): void
    {
        app(TestDatabaseGuard::class)->assertSafe();
        TestSandboxLease::verifyOwned(DB::connection());
        TestSchemaLifecycle::assertOutsideTransaction(DB::connection());
        if ((int) DB::selectOne('SELECT @@SESSION.foreign_key_checks AS enabled')->enabled !== 1) {
            throw new LogicException('Historical migration tests require native foreign keys throughout.');
        }
        TestSchemaLifecycle::invalidate();
    }
}
