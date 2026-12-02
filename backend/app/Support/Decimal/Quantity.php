<?php

declare(strict_types=1);

namespace App\Support\Decimal;

final readonly class Quantity extends DecimalValue
{
    protected const int PRECISION = 18;

    protected const int SCALE = 3;
}
