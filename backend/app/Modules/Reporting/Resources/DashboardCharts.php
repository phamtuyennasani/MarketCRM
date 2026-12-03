<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Resources;

use App\Modules\Reporting\Services\ReportMath;

final class DashboardCharts
{
    /**
     * Aggregate the complete authorized result before report pagination.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  list<array<string, mixed>>  $periods
     * @return array{periods:list<array{id:string,label:string,value:string}>,sites:array<string,string>}
     */
    public static function sales(array $rows, array $periods): array
    {
        $timeline = [];
        foreach ($periods as $period) {
            $timeline[$period['id']] = ['id' => $period['id'], 'label' => $period['label'], 'value' => '0'];
        }
        $sites = [];
        foreach ($rows as $row) {
            $period = $row['period']['id'];
            $timeline[$period] ??= ['id' => $period, 'label' => $row['period']['label'], 'value' => '0'];
            $timeline[$period]['value'] = ReportMath::add($timeline[$period]['value'], $row['net_sales_amount'], 0);
            $sites[$row['site_id']] = ReportMath::add($sites[$row['site_id']] ?? '0', $row['net_sales_amount'], 0);
        }

        return ['periods' => array_values($timeline), 'sites' => $sites];
    }

    /** Format exact decimal strings without rounding large monetary totals through float. */
    public static function number(string|int|null $value, int $decimals = 0): string
    {
        if ($value === null) {
            return 'Chưa xác định';
        }
        $parts = explode('.', (string) $value, 2);
        $integer = preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $parts[0]);

        return $integer.($decimals > 0 ? ','.str_pad(substr($parts[1] ?? '', 0, $decimals), $decimals, '0') : '');
    }

    public static function compact(float $value): string
    {
        [$divisor, $suffix] = match (true) {
            abs($value) >= 1_000_000_000 => [1_000_000_000, ' tỷ'],
            abs($value) >= 1_000_000 => [1_000_000, ' tr'],
            abs($value) >= 1_000 => [1_000, ' nghìn'],
            default => [1, ''],
        };

        return rtrim(rtrim(number_format($value / $divisor, 1, ',', '.'), '0'), ',').$suffix;
    }

    /**
     * Only geometry uses float; the source totals and labels stay exact.
     * Both positive and negative amounts share one zero baseline.
     *
     * @param  list<array{id:string,label:string,value:string}>  $items
     * @return array{items:list<array<string,mixed>>,ticks:list<array{position:float,label:string}>,zero:float,empty:bool}
     */
    public static function bars(array $items): array
    {
        $values = array_map(fn (array $item): float => (float) $item['value'], $items);
        $high = max(0.0, ...($values ?: [0.0]));
        $low = min(0.0, ...($values ?: [0.0]));
        $empty = $high === 0.0 && $low === 0.0;
        $step = 1.0;
        if (! $empty) {
            $roughStep = ($high - $low) / 4;
            $magnitude = 10 ** floor(log10($roughStep));
            $normalized = $roughStep / $magnitude;
            $step = max(1.0, $magnitude * match (true) {
                $normalized <= 1 => 1, $normalized <= 2 => 2, $normalized <= 2.5 => 2.5,
                $normalized <= 5 => 5, default => 10,
            });
            $high = ceil($high / $step) * $step;
            $low = floor($low / $step) * $step;
        }
        $span = $empty ? 1.0 : $high - $low;
        $zero = $high / $span * 100;
        $bars = [];
        foreach ($items as $item) {
            $value = (float) $item['value'];
            $bars[] = [...$item, 'formatted' => self::number($item['value']), 'negative' => $value < 0,
                'top' => ($high - max(0.0, $value)) / $span * 100,
                'size' => abs($value) / $span * 100];
        }
        $ticks = [];
        for ($tick = $high; $tick >= $low - $step / 2; $tick -= $step) {
            $ticks[] = ['position' => ($high - $tick) / $span * 100, 'label' => self::compact($tick)];
        }

        return ['items' => $bars, 'ticks' => $ticks, 'zero' => $zero, 'empty' => $empty];
    }
}
