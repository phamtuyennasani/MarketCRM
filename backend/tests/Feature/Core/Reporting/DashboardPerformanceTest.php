<?php

namespace Tests\Feature\Core\Reporting;

use App\Models\TransferDiscrepancy;
use App\Modules\Reporting\Queries\ReportQuery;
use App\Support\Clock\Clock;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Core\TransferCompensations\TransferCompensationTestCase;
use Tests\Unit\Shared\FrozenClock;

class DashboardPerformanceTest extends TransferCompensationTestCase
{
    public function test_dashboard_batches_excess_resolution_reads_without_changing_historical_quantities_or_site_scope(): void
    {
        Queue::fake();
        $transfer = $this->compensationFixture(countCorrection: false, secondTransfer: true);
        $this->assertSame(2, TransferDiscrepancy::query()->where('type', 'EXCESS')->count());
        $before = app(Clock::class)->now();
        $capture = false;
        $resolutionQueries = [];
        DB::listen(function (QueryExecuted $query) use (&$capture, &$resolutionQueries): void {
            if ($capture && $query->connectionName === 'mysql_report'
                && str_contains($query->sql, 'transfer_discrepancy_links') && str_contains(strtolower($query->sql), 'sum(')) {
                $resolutionQueries[] = $query->sql;
            }
        });
        $filters = ['site_ids' => [$this->site->id, $this->destination->id], 'include_costs' => false];
        $capture = true;
        $original = app(ReportQuery::class)->read($this->actor, 'dashboard', $filters);
        $capture = false;
        $this->assertSame('2.000', $original['summary']['stock']['unverified_excess_qty']);
        $this->assertCount(1, $resolutionQueries, 'Dashboard must resolve both excess declarations with one aggregate query.');

        app()->instance(Clock::class, new FrozenClock($before->modify('+1 minute')));
        $case = $this->createCompensation($transfer, $this->compensationInput($transfer, '0.4', 'PERFORMANCE-PARTIAL'));
        $this->confirmBoth($transfer, $case);
        $this->resolveCompensation($transfer, $case);

        foreach ([[$before->format('Y-m-d\TH:i:s.u\Z'), '2.000'],
            [app(Clock::class)->now()->format('Y-m-d\TH:i:s.u\Z'), '1.600']] as [$asOf, $expected]) {
            $resolutionQueries = [];
            $capture = true;
            $report = app(ReportQuery::class)->read($this->actor, 'dashboard', [...$filters, 'as_of' => $asOf]);
            $capture = false;
            $this->assertSame($expected, $report['summary']['stock']['unverified_excess_qty']);
            $this->assertCount(1, $resolutionQueries);
        }

        $resolutionQueries = [];
        $capture = true;
        $sourceOnly = app(ReportQuery::class)->read($this->actor, 'dashboard', [...$filters, 'site_ids' => [$this->site->id]]);
        $capture = false;
        $this->assertSame('0.000', $sourceOnly['summary']['stock']['unverified_excess_qty']);
        $this->assertSame([], $resolutionQueries, 'A scope with no excess must not scan resolution links.');
    }
}
