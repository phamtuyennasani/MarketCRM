<?php

declare(strict_types=1);

namespace Tests\Unit\Reporting;

use App\Modules\Reporting\Financial\Services\FinancialReportWindow;
use App\Support\Errors\DomainError;
use Illuminate\Database\Connection;
use PHPUnit\Framework\TestCase;

final class ReportBoundsTest extends TestCase
{
    public function test_nested_proven_records_are_bounded_and_repeated_snapshot_copies_count_once(): void
    {
        $records = [];
        for ($number = 0; $number < 20000; $number++) {
            $records[] = ['id' => 'proven-record-'.$number];
        }
        FinancialReportWindow::limitSources(['snapshots' => $records, 'copied_ancestors' => $records]);
        $this->addToAssertionCount(1);
        $this->expectException(DomainError::class);
        FinancialReportWindow::limitSources(['snapshots' => $records, 'next' => ['id' => 'one-more-record']]);
    }

    public function test_report_source_refuses_to_create_a_snapshot_implicitly_or_read_outside_one(): void
    {
        $connection = new Connection(static fn () => throw new \RuntimeException('No database may be opened.'), config: ['name' => 'mysql_report']);
        try {
            new FinancialReportWindow($connection, ['as_of' => '2026-12-03T00:00:00Z'], null);
            $this->fail('The caller must own the report transaction.');
        } catch (DomainError $error) {
            $this->assertSame('FINANCIAL_REPORT_SNAPSHOT_REQUIRED', $error->errorCode);
        }
    }
}
