<?php

declare(strict_types=1);

namespace Tests\Unit\Shared;

use App\Modules\Reporting\Resources\ReportLabels;
use App\Support\Display\MoneyFormatter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MoneyFormatterTest extends TestCase
{
    public function test_currency_keeps_unknown_zero_negative_and_large_exact_values_distinct(): void
    {
        $this->assertSame('Chưa xác định', MoneyFormatter::currency(null));
        $this->assertSame('Chưa xác định', MoneyFormatter::currency(''));
        $this->assertSame('Chưa nhập', MoneyFormatter::currency(null, 'Chưa nhập'));
        $this->assertSame('0 đ', MoneyFormatter::currency('0'));
        $this->assertSame('0 đ', MoneyFormatter::currency(0));
        $this->assertSame('-10.000 đ', MoneyFormatter::currency('-10000'));
        $this->assertSame('99.999.999.999.999.999.999 đ', MoneyFormatter::currency('99999999999999999999'));
        $this->assertSame('12.345,6789 đ', MoneyFormatter::currency('12345.6789'));
    }

    #[DataProvider('amounts')]
    public function test_formats_exact_amounts_for_vietnamese_display(?string $value, string $expected): void
    {
        $this->assertSame($expected, MoneyFormatter::format($value));
    }

    public static function amounts(): array
    {
        return [
            'missing' => [null, '—'],
            'empty' => ['', '—'],
            'zero' => ['0', '0'],
            'integer price' => ['12500.0000', '12.500'],
            'million' => ['1000000', '1.000.000'],
            'unit price precision' => ['12345.6789', '12.345,6789'],
            'trim fractional zeroes' => ['12345.1200', '12.345,12'],
            'negative correction' => ['-180000', '-180.000'],
            'fractional correction' => ['-0.0000001', '-0,0000001'],
            'negative zero' => ['-000.0000', '0'],
            'leading zeroes' => ['00012500.0100', '12.500,01'],
            'money limit' => ['99999999999999999999', '99.999.999.999.999.999.999'],
            'exact calculated total' => ['9999999999999999999999999999999.1234567', '9.999.999.999.999.999.999.999.999.999.999,1234567'],
            'placeholder' => ['Chờ giá', 'Chờ giá'],
        ];
    }

    public function test_empty_amounts_keep_the_contextual_placeholder(): void
    {
        $this->assertSame('Chờ giá', MoneyFormatter::format(null, 'Chờ giá'));
        $this->assertSame('Chưa biết', MoneyFormatter::format('', 'Chưa biết'));
    }

    public function test_report_metrics_format_money_and_keep_quantities_counts_and_unknowns(): void
    {
        $metrics = ReportLabels::metrics([
            'net_sales_amount' => '1000000', 'unit_cost' => '12345.6789',
            'sold_qty' => '1000.125', 'orders_count' => 1000,
            'cost_version' => 1000, 'gross_profit_amount' => null,
        ]);

        $this->assertSame('1.000.000', $metrics['Doanh thu ròng (đ)']);
        $this->assertSame('12.345,6789', $metrics['Giá nhập chọn (đ/kg)']);
        $this->assertSame('1000.125', $metrics['Đã bán sau đảo (kg)']);
        $this->assertSame(1000, $metrics['Số đơn']);
        $this->assertSame(1000, $metrics['Phiên giá được chọn']);
        $this->assertNull($metrics['Lãi gộp bán hàng (đ)']);
    }
}
