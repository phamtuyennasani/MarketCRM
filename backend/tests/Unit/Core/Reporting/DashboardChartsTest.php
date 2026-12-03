<?php

declare(strict_types=1);

namespace Tests\Unit\Core\Reporting;

use App\Modules\Reporting\Resources\DashboardCharts;
use PHPUnit\Framework\TestCase;

class DashboardChartsTest extends TestCase
{
    public function test_series_include_all_rows_in_period_order_and_preserve_exact_large_totals(): void
    {
        $rows = array_fill(0, 25, ['site_id' => 'a', 'period' => ['id' => 'late', 'label' => 'Kỳ sau'], 'net_sales_amount' => '1000']);
        $rows[] = ['site_id' => 'b', 'period' => ['id' => 'early', 'label' => 'Kỳ trước'], 'net_sales_amount' => '9007199254740993'];
        $rows[] = ['site_id' => 'b', 'period' => ['id' => 'early', 'label' => 'Kỳ trước'], 'net_sales_amount' => '-1'];
        $charts = DashboardCharts::sales($rows, [
            ['id' => 'early', 'label' => 'Kỳ trước'], ['id' => 'empty', 'label' => 'Kỳ không phát sinh'], ['id' => 'late', 'label' => 'Kỳ sau'],
        ]);

        $this->assertSame(['early', 'empty', 'late'], array_column($charts['periods'], 'id'));
        $this->assertSame(['9007199254740992', '0', '25000'], array_column($charts['periods'], 'value'));
        $this->assertSame(['a' => '25000', 'b' => '9007199254740992'], $charts['sites']);
        $this->assertSame('9.007.199.254.740.993', DashboardCharts::number('9007199254740993'));
    }

    public function test_negative_revenue_uses_the_same_scale_and_zero_baseline_as_positive_revenue(): void
    {
        $chart = DashboardCharts::bars([
            ['id' => 'a', 'label' => 'Bán', 'value' => '300'],
            ['id' => 'b', 'label' => 'Trả', 'value' => '-100'],
        ]);

        $this->assertFalse($chart['empty']);
        $this->assertSame(75.0, $chart['zero']);
        $this->assertSame(0.0, $chart['items'][0]['top']);
        $this->assertSame(75.0, $chart['items'][0]['size']);
        $this->assertSame(75.0, $chart['items'][1]['top']);
        $this->assertSame(25.0, $chart['items'][1]['size']);
        $this->assertTrue($chart['items'][1]['negative']);
        $this->assertSame('-100', $chart['items'][1]['formatted']);
    }

    public function test_zero_and_unknown_are_distinct_and_empty_series_do_not_create_fake_bars(): void
    {
        $this->assertTrue(DashboardCharts::bars([])['empty']);
        $zero = DashboardCharts::bars([['id' => 'a', 'label' => 'Chưa bán', 'value' => '0']]);
        $this->assertTrue($zero['empty']);
        $this->assertSame(0.0, $zero['items'][0]['size']);
        $this->assertSame('0', DashboardCharts::number('0'));
        $this->assertSame('Chưa xác định', DashboardCharts::number(null));
        $this->assertSame('-1.234,050', DashboardCharts::number('-1234.050', 3));
    }

    public function test_axis_uses_readable_intervals_and_includes_zero_for_returns(): void
    {
        $chart = DashboardCharts::bars([
            ['id' => 'a', 'label' => 'Bán', 'value' => '3000000'],
            ['id' => 'b', 'label' => 'Trả', 'value' => '-750000'],
        ]);

        $this->assertSame(['3 tr', '2 tr', '1 tr', '0', '-1 tr'], array_column($chart['ticks'], 'label'));
        $this->assertSame(75.0, $chart['zero']);
        $this->assertSame(18.75, $chart['items'][1]['size']);
        $small = DashboardCharts::bars([['id' => 'a', 'label' => 'Kỳ', 'value' => '1']]);
        $this->assertSame(['1', '0'], array_column($small['ticks'], 'label'));
    }
}
