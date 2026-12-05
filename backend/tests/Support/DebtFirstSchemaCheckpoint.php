<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Support\Database\TestDatabaseGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;

/** Suspend only an empty DEBT_FIRST dependency while testing a pre-M10 physical checkpoint. */
final class DebtFirstSchemaCheckpoint
{
    private const MIGRATION = '2026_12_04_030000_add_debt_first_return_settlement_support';

    /** @return array{column_present:bool,checks:array<string,string>,migrations:list<array<string,mixed>>}|null */
    public static function removeEmpty(): ?array
    {
        self::guard();
        $state = self::currentState();
        if (! $state['column_present']) {
            if ($state['migrations'] !== []) {
                throw new LogicException('DEBT_FIRST migration record exists without its policy column.');
            }

            return null;
        }
        if (DB::table('return_financial_resolutions')->exists()) {
            throw new LogicException('Historical checkpoints require an empty return financial schema.');
        }
        (require database_path('migrations/payments/'.self::MIGRATION.'.php'))->down();
        DB::table('migrations')->where('migration', self::MIGRATION)->delete();

        return $state;
    }

    /** @param array{column_present:bool,checks:array<string,string>,migrations:list<array<string,mixed>>}|null $state */
    public static function restore(?array $state): void
    {
        if ($state === null) {
            return;
        }
        self::guard();
        if (! Schema::hasTable('return_financial_resolutions') || Schema::hasColumn('return_financial_resolutions', 'settlement_policy')
            || DB::table('migrations')->where('migration', self::MIGRATION)->exists()) {
            throw new LogicException('DEBT_FIRST restoration requires M10 with its later policy dependency absent.');
        }
        (require database_path('migrations/payments/'.self::MIGRATION.'.php'))->up();
        if ($state['migrations'] !== []) {
            DB::table('migrations')->insert($state['migrations']);
        }
    }

    /** @return array{column_present:bool,checks:array<string,string>,migrations:list<array<string,mixed>>} */
    public static function currentState(): array
    {
        $checks = [];
        foreach (DB::select("SELECT CONSTRAINT_NAME AS name, CHECK_CLAUSE AS clause FROM information_schema.check_constraints
            WHERE constraint_schema=DATABASE() AND constraint_name IN ('rfr_policy_check','rfr_phase_check','rfr_money_check','rfr_account_check','rfr_legacy_check')
            ORDER BY CONSTRAINT_NAME") as $row) {
            $checks[$row->name] = $row->clause;
        }

        return ['column_present' => Schema::hasColumn('return_financial_resolutions', 'settlement_policy'), 'checks' => $checks,
            'migrations' => DB::table('migrations')->where('migration', self::MIGRATION)->orderBy('id')->get()->map(fn ($row): array => (array) $row)->all()];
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
