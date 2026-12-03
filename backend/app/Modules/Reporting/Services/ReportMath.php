<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Services;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

final class ReportMath
{
    public static function add(string $left, string $right, int $scale = 3): string
    {
        return (string) BigDecimal::of($left)->plus($right)->toScale($scale);
    }

    public static function negate(string $value, int $scale = 3): string
    {
        return (string) BigDecimal::of($value)->negated()->toScale($scale);
    }

    public static function money(string $value): string
    {
        // Aggregate bounds are independent of the precision of a single sale.
        return (string) BigDecimal::of($value)->toScale(0, RoundingMode::HalfUp);
    }

    public static function product(string $qty, string $price): string
    {
        return (string) BigDecimal::of($qty)->multipliedBy($price)->toScale(7);
    }
}
