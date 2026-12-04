<?php

declare(strict_types=1);

namespace App\Support\Display;

final class MoneyFormatter
{
    /** Keep an unknown amount distinct from a confirmed zero. */
    public static function currency(string|int|null $value, string $empty = 'Chưa xác định'): string
    {
        return $value === null || $value === '' ? $empty : self::format((string) $value).' đ';
    }

    /** Format exact stored decimals for Vietnamese display without converting to float. */
    public static function format(?string $value, string $empty = '—'): string
    {
        if ($value === null || $value === '') {
            return $empty;
        }
        if (! preg_match('/\A(-?)(\d+)(?:\.(\d+))?\z/D', $value, $parts)) {
            return $value;
        }

        $integer = ltrim($parts[2], '0') ?: '0';
        $fraction = rtrim($parts[3] ?? '', '0');
        $negative = $parts[1] === '-' && ($integer !== '0' || $fraction !== '');
        $grouped = preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $integer);

        return ($negative ? '-' : '').$grouped.($fraction !== '' ? ','.$fraction : '');
    }
}
