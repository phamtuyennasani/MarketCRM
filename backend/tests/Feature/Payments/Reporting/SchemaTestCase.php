<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Reporting;

use App\Models\ReportExport;
use App\Models\Site;
use App\Models\User;
use App\Support\Backup\ShowCreateChecks;
use App\Support\Clock\Clock;
use App\Support\Database\TestDatabaseGuard;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TestSandboxLease;
use Tests\Support\TestSchemaLifecycle;
use Tests\Support\UsesCommittedTransferDatabase;

/** Physical artifact metadata fixtures; no report query, financial calculation or B18 acceptance is claimed. */
abstract class SchemaTestCase extends TestCase
{
    use DatabaseMigrations, UsesCommittedTransferDatabase {
        UsesCommittedTransferDatabase::runDatabaseMigrations insteadof DatabaseMigrations;
    }

    protected const M12 = '2026_12_03_050000_extend_financial_report_exports';

    protected const LEGACY = ['dashboard', 'sales', 'stock', 'costs', 'waste', 'transfers'];

    protected const FINANCIAL = ['pay_revenue', 'pay_collections', 'pay_receivables', 'pay_refunds', 'pay_cash', 'pay_handovers'];

    protected User $actor;

    protected Site $site;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actor = User::factory()->create();
        $this->site = Site::factory()->create();
        $this->assertSame(1, (int) DB::selectOne('SELECT @@SESSION.foreign_key_checks AS enabled')->enabled);
    }

    protected function beforeRefreshingDatabase(): void
    {
        app(TestDatabaseGuard::class)->assertSafe();
    }

    protected function migrateUp(): void
    {
        (require database_path('migrations/payments/'.self::M12.'.php'))->up();
    }

    protected function migrateDown(): void
    {
        (require database_path('migrations/payments/'.self::M12.'.php'))->down();
    }

    protected function ddl(callable $command): void
    {
        app(TestDatabaseGuard::class)->assertSafe();
        TestSandboxLease::verifyOwned(DB::connection());
        TestSchemaLifecycle::assertOutsideTransaction(DB::connection());
        $this->assertSame(1, (int) DB::selectOne('SELECT @@SESSION.foreign_key_checks AS enabled')->enabled);
        TestSchemaLifecycle::invalidate();
        $command();
    }

    /** @param array<string,mixed> $changes */
    protected function artifact(string $kind, array $changes = []): ReportExport
    {
        $id = (string) Str::uuid();
        $csv = "\xEF\xBB\xBFLoại,Giá trị\r\nĐối chiếu,100000\r\n";

        return ReportExport::query()->create([
            'id' => $id, 'created_by' => $this->actor->id, 'site_id' => $this->site->id, 'kind' => $kind,
            'status' => 'READY', 'version' => 1, 'costs_included' => false, 'scope_site_ids' => [$this->site->id],
            'permission_requirements' => ['reports.view'], 'filters' => ['site_ids' => [$this->site->id]],
            'cost_versions' => [], 'source_manifest' => ['schema' => 1], 'result_snapshot' => ['schema' => 1],
            'as_of' => app(Clock::class)->now(), 'cost_as_of' => app(Clock::class)->now(), 'data_as_of' => app(Clock::class)->now(),
            'disk' => 'local', 'storage_path' => 'reports/'.$id.'.csv', 'filename' => 'marketcrm-'.$kind.'-'.$id.'.csv',
            'mime_type' => 'text/csv; charset=UTF-8', 'size' => strlen($csv), 'sha256' => hash('sha256', $csv), 'csv_content' => $csv,
            ...$changes,
        ]);
    }

    protected function reject(callable $command, int $nativeCode): void
    {
        try {
            $command();
            $this->fail('Expected native constraint refusal.');
        } catch (QueryException $error) {
            $this->assertSame($nativeCode, $error->errorInfo[1]);
        }
    }

    /** @return list<array<string,mixed>> */
    protected function repository(): array
    {
        return array_values(DB::table('migrations')->orderBy('id')->get()->map(fn ($row): array => (array) $row)->all());
    }

    /** @return list<array<string,mixed>> */
    protected function artifactRows(): array
    {
        return array_values(DB::table('report_exports')->orderBy('id')->get()->map(fn ($row): array => (array) $row)->all());
    }

    /** @return array<string,string> */
    protected function checks(): array
    {
        $row = (array) DB::selectOne('SHOW CREATE TABLE report_exports');

        return ShowCreateChecks::extract($row['Create Table']);
    }
}
