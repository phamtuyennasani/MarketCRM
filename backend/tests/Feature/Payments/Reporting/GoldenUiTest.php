<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Reporting;

use App\Livewire\Reports\Payments\ReportPage;
use DOMDocument;
use DOMXPath;
use Livewire\Livewire;

final class GoldenUiTest extends GoldenReportTestCase
{
    public function test_six_livewire_reports_show_independent_two_shift_oracles_and_original_effective_differences(): void
    {
        $g = $this->goldenReports();
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
        $before = $this->rowDigests();
        $input = ['site_ids' => [$this->site->id], 'as_of' => $g['as_of'], 'business_period_id' => $g['period_a']];
        foreach (['ORIGINAL' => ['2.000.000 đ', '0 đ'], 'EFFECTIVE' => ['1.800.000 đ', '200.000 đ']] as $mode => [$debt, $refund]) {
            $page = Livewire::withQueryParams([...$input, 'mode' => $mode])->test(ReportPage::class, ['kind' => 'collections']);
            $this->assertReportMetric($page->html(), 'financial-summary-current_sale_amount', '7.000.000 đ');
            $this->assertReportMetric($page->html(), 'financial-summary-debt_collection_amount', $debt);
            $this->assertReportMetric($page->html(), 'financial-summary-historical_refund_amount', $refund);
            $this->assertReportMetric($page->html(), 'financial-summary-retained_amount', '9.000.000 đ');
            $page->assertSee('Người thu C')->assertSee('Mở phiếu thu');
        }
        foreach ([
            ['revenue', 'period_a', 'financial-summary-net_sales_amount', '10.000.000 đ'],
            ['receivables', 'period_b', 'financial-summary-closing_amount', '3.300.000 đ'],
            ['refunds', 'period_b', 'financial-summary-actual_paid_amount', '200.000 đ'],
            ['cash', 'period_a', 'financial-row-difference_amount', '-10.000 đ'],
            ['handovers', 'period_a', 'financial-summary-accepted_amount', '1.190.000 đ'],
        ] as [$kind, $period, $selector, $expected]) {
            $page = Livewire::withQueryParams([...$input, 'business_period_id' => $g[$period]])->test(ReportPage::class, ['kind' => $kind]);
            $this->assertReportMetric($page->html(), $selector, $expected);
            if ($kind === 'cash') {
                $this->assertReportMetric($page->html(), 'financial-row-available_amount', 'Chưa xác định');
            }
        }
        $this->assertSame($before, $this->rowDigests());
    }

    private function assertReportMetric(string $html, string $selector, string $expected): void
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        try {
            $this->assertTrue($document->loadHTML('<?xml encoding="UTF-8">'.$html));
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $nodes = (new DOMXPath($document))->query('//*[@dusk="'.$selector.'"]');
        $this->assertNotFalse($nodes);
        $this->assertSame(1, $nodes->length, 'One exact report metric: '.$selector);
        $this->assertSame($expected, trim($nodes->item(0)?->textContent ?? ''), $selector);
    }
}
