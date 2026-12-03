<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Reporting;

use App\Models\ReportExport;
use App\Modules\Reporting\Financial\Data\FinancialReportFilters;
use App\Modules\Reporting\Financial\Queries\FinancialReportQuery;
use App\Modules\Reporting\Financial\Services\FinancialReportExportService;

final class GoldenReportsTest extends GoldenReportTestCase
{
    public function test_two_actual_shifts_match_independent_revenue_debt_refund_cash_custody_and_csv_oracles(): void
    {
        $g = $this->goldenReports();
        $query = app(FinancialReportQuery::class);
        $a = ['site_ids' => [$this->site->id], 'business_period_id' => $g['period_a'], 'as_of' => $g['as_of']];
        $b = [...$a, 'business_period_id' => $g['period_b']];
        $before = $this->rowDigests();
        $revenueA = $query->read($this->actor, 'pay_revenue', $a);
        $revenueB = $query->read($this->actor, 'pay_revenue', $b);
        $this->assertSame(['10000000', 1, '100.000'], [$revenueA['summary']['net_sales_amount'], $revenueA['summary']['orders_count'], $revenueA['summary']['net_sold_qty']]);
        $this->assertSame(['0', 0, '0.000'], [$revenueB['summary']['net_sales_amount'], $revenueB['summary']['orders_count'], $revenueB['summary']['net_sold_qty']]);
        $original = $query->read($this->actor, 'pay_collections', [...$a, 'mode' => 'ORIGINAL']);
        $effective = $query->read($this->actor, 'pay_collections', [...$a, 'mode' => 'EFFECTIVE']);
        $this->assertSame(['7000000', '2000000', '0', '9000000'], $this->receiptTotals($original));
        $this->assertSame(['7000000', '1800000', '200000', '9000000'], $this->receiptTotals($effective));
        $activity = $query->read($this->actor, 'pay_collections', $b);
        $this->assertSame(['0', '-200000', '200000', '0'], [$activity['summary']['retained_amount'], $activity['summary']['correction_debt_collection_delta'],
            $activity['summary']['correction_refund_delta'], $activity['summary']['correction_retained_delta']]);
        $seller = $query->read($this->actor, 'pay_collections', [...$a, 'seller_id' => $g['seller_id']]);
        $collector = $query->read($this->actor, 'pay_collections', [...$a, 'collector_id' => $g['collector_id']]);
        $this->assertSame(['7000000', '2000000'], [$seller['summary']['retained_amount'], $collector['summary']['retained_amount']]);
        $this->assertSame('1800000', $collector['summary']['debt_collection_amount']);
        $debtA = $query->read($this->actor, 'pay_receivables', $a);
        $debtB = $query->read($this->actor, 'pay_receivables', $b);
        $this->assertSame(['2100000', '1000000', '3100000'], $this->debtTotals($debtA));
        $this->assertSame(['3100000', '200000', '3300000'], $this->debtTotals($debtB));
        $oldDebt = $query->read($this->actor, 'pay_receivables', [...$a, 'as_of' => $g['before_correction']]);
        $this->assertSame('3100000', $oldDebt['summary']['closing_amount']);
        $refundA = $query->read($this->actor, 'pay_refunds', $a);
        $refundB = $query->read($this->actor, 'pay_refunds', $b);
        $this->assertSame(['250000', '0', '250000', '0'], $this->refundTotals($refundA));
        $this->assertSame(['0', '200000', '200000', '0'], $this->refundTotals($refundB));
        $pending = $query->read($this->actor, 'pay_refunds', [...$b, 'as_of' => $g['pending_at']]);
        $partial = $query->read($this->actor, 'pay_refunds', [...$b, 'as_of' => $g['partial_at']]);
        $this->assertSame(['200000', '100000', '100000'], [$pending['summary']['remaining_amount'], $pending['summary']['reserved_amount'], $pending['summary']['available_amount']]);
        $this->assertSame(['100000', '0', '100000'], [$partial['summary']['remaining_amount'], $partial['summary']['reserved_amount'], $partial['summary']['available_amount']]);
        $cashA = $query->read($this->actor, 'pay_cash', $a);
        $cashB = $query->read($this->actor, 'pay_cash', $b);
        $this->assertSame(['1250000', '1240000', '-10000'], [$cashA['rows'][0]['expected_amount'], $cashA['rows'][0]['counted_amount'], $cashA['rows'][0]['difference_amount']]);
        $this->assertSame(['540000', '540000', '0'], [$cashB['rows'][0]['expected_amount'], $cashB['rows'][0]['counted_amount'], $cashB['rows'][0]['difference_amount']]);
        $this->assertArrayNotHasKey('expected_amount', $cashB['summary']);
        $custody = $query->read($this->actor, 'pay_handovers', $a);
        $this->assertSame(['1240000', '1190000', '50000', '0', '740000', '0'], [$custody['summary']['sent_amount'], $custody['summary']['accepted_amount'],
            $custody['summary']['documented_amount'], $custody['summary']['outstanding_amount'], $custody['summary']['used_next_shift_amount'], $custody['summary']['unused_next_shift_amount']]);
        $this->assertSame($before, $this->rowDigests());
        $input = app(FinancialReportFilters::class)->requestValues($effective['filters']);
        $export = app(FinancialReportExportService::class)->create($this->actor, 'pay_collections', 'golden-export-A',
            [...$input, 'expected_source_fingerprint' => $effective['source_fingerprint']]);
        $artifact = ReportExport::query()->whereKey($export['export_id'])->firstOrFail();
        $this->assertSame($effective['source_fingerprint'], $artifact->source_manifest['source_fingerprint']);
        $this->assertRefundResult($effective['summary'], $artifact->result_snapshot['summary']);
        $this->assertSame(hash('sha256', $artifact->csv_content), $export['sha256']);
        $this->assertCsvSummary($artifact->csv_content, ['current_sale_amount' => '7000000', 'debt_collection_amount' => '1800000',
            'historical_refund_amount' => '200000', 'retained_amount' => '9000000']);
        $this->assertLedgersReconcile();
    }

    /** @param array<string,mixed> $report
     * @return list<string>
     */
    private function receiptTotals(array $report): array
    {
        return array_map(fn (string $key): string => $report['summary'][$key], ['current_sale_amount', 'debt_collection_amount', 'historical_refund_amount', 'retained_amount']);
    }

    /** @param array<string,mixed> $report
     * @return list<string>
     */
    private function debtTotals(array $report): array
    {
        return array_map(fn (string $key): string => $report['summary'][$key], ['opening_amount', 'movement_amount', 'closing_amount']);
    }

    /** @param array<string,mixed> $report
     * @return list<string>
     */
    private function refundTotals(array $report): array
    {
        return array_map(fn (string $key): string => $report['summary'][$key], ['opening_remaining_amount', 'approved_amount', 'actual_paid_amount', 'closing_remaining_amount']);
    }

    /** @param array<string,string> $expected */
    private function assertCsvSummary(string $csv, array $expected): void
    {
        $stream = fopen('php://temp', 'w+b');
        if ($stream === false) {
            throw new \RuntimeException('Cannot parse captured golden CSV.');
        }
        try {
            fwrite($stream, $csv);
            rewind($stream);
            $summary = [];
            $reading = false;
            while (($row = fgetcsv($stream, escape: '')) !== false) {
                if ($row === ['summary', 'value']) {
                    $reading = true;

                    continue;
                }
                if ($reading && $row === [null]) {
                    break;
                }
                if ($reading) {
                    $summary[$row[0]] = $row[1];
                }
            }
            foreach ($expected as $key => $value) {
                $this->assertSame($value, $summary[$key]);
            }
        } finally {
            fclose($stream);
        }
    }
}
