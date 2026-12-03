<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Support\Database\TestDatabaseGuard;
use Illuminate\Support\Facades\DB;
use LogicException;

/** Preserve the exact M12 repository identity when a test rebuilds the older B11 table. */
final class FinancialReportSchemaCheckpoint
{
    private const MIGRATION = '2026_12_03_050000_extend_financial_report_exports';

    /** @return list<array<string,mixed>>|null */
    public static function remove(): ?array
    {
        self::guard();
        $records = DB::table('migrations')->where('migration', self::MIGRATION)->get()
            ->map(fn ($row): array => ['id' => $row->id, 'migration' => $row->migration, 'batch' => $row->batch])->all();
        if ($records === []) {
            return null;
        }
        // Production down permits legacy B11 rows, but never financial artifacts.
        (require database_path('migrations/payments/'.self::MIGRATION.'.php'))->down();
        DB::table('migrations')->where('migration', self::MIGRATION)->delete();

        return array_values($records);
    }

    /** @param list<array<string,mixed>>|null $records */
    public static function restore(?array $records): void
    {
        if ($records === null) {
            return;
        }
        self::guard();
        if (DB::table('migrations')->where('migration', self::MIGRATION)->exists()) {
            throw new LogicException('M12 checkpoint restoration requires its migration repository row to be absent.');
        }
        (require database_path('migrations/payments/'.self::MIGRATION.'.php'))->up();
        DB::table('migrations')->insert($records);
    }

    private static function guard(): void
    {
        app(TestDatabaseGuard::class)->assertSafe();
        TestSandboxLease::verifyOwned(DB::connection());
        TestSchemaLifecycle::assertOutsideTransaction(DB::connection());
        if ((int) DB::selectOne('SELECT @@SESSION.foreign_key_checks AS enabled')->enabled !== 1) {
            throw new LogicException('Report checkpoint tests require native foreign keys throughout.');
        }
        TestSchemaLifecycle::invalidate();
    }
}
