<?php

declare(strict_types=1);

namespace App\Support\Decimal;

use Brick\Math\BigDecimal;
use OverflowException;

final readonly class UnitPrice extends DecimalValue
{
    protected const int PRECISION = 18;

    protected const int SCALE = 4;

    /** Exact DECIMAL(38,7) amount before group rounding and lot allocation. */
    public function amountFor(Quantity $quantity): BigDecimal
    {
        $amount = $this->value->multipliedBy($quantity->toBigDecimal())->toScale(7);
        if ($amount->abs()->isGreaterThanOrEqualTo(BigDecimal::of('1'.str_repeat('0', 31)))) {
            throw new OverflowException('Line amount exceeds DECIMAL(38,7).');
        }

        return $amount;
    }
}
