<?php

namespace Tests\Feature\Core\Reporting;

use App\Modules\Reporting\Queries\ReportQuery;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Core\TransferCompensations\TransferCompensationTestCase;

class CompensationReportTest extends TransferCompensationTestCase
{
    public static function modes(): array
    {
        return [[true], [false]];
    }

    #[DataProvider('modes')]
    public function test_compensation_flows_preserve_original_dispatch_and_do_not_double_add_the_state_cache(bool $countCorrection): void
    {
        Queue::fake();
        $transfer = $this->compensationFixture(countCorrection: $countCorrection);
        $case = $this->createCompensation($transfer);
        $this->confirmBoth($transfer, $case);
        $this->resolveCompensation($transfer, $case, 'report-resolve');
        $filters = ['site_ids' => [$this->site->id, $this->destination->id]];
        $report = app(ReportQuery::class)->read($this->actor, 'stock', $filters);
        $this->assertSame('21.000', $report['summary']['stock']['system_stock_qty']);
        $this->assertSame('0.000', $report['summary']['stock']['transit_qty']);
        $this->assertSame('0.000', $report['summary']['stock']['unverified_excess_qty']);
        $this->assertSame('20.000', $report['summary']['flows']['transfer_out_qty']);
        $this->assertSame('20.000', $report['summary']['flows']['transfer_in_qty']);
        $this->assertSame('1.000', $report['summary']['flows']['additional_transfer_out_qty']);
        $this->assertSame('1.000', $report['summary']['flows']['additional_transfer_in_qty']);
        $this->assertSame($countCorrection ? '-1.000' : '0.000', $report['summary']['flows']['count_adjustment_qty']);
        $this->assertSame($countCorrection ? '1.000' : '0.000', $report['summary']['flows']['count_compensation_qty']);
        $transfers = app(ReportQuery::class)->read($this->actor, 'transfers', $filters);
        $this->assertSame('20.000', $transfers['summary']['transfers']['dispatched_qty']);
        $this->assertSame('1.000', $transfers['summary']['transfers']['additional_dispatched_qty']);
        $this->assertSame('1.000', $transfers['summary']['transfers']['additional_received_qty']);
        $this->assertSame('0.000', $transfers['summary']['transfers']['excess_qty']);
    }
}
