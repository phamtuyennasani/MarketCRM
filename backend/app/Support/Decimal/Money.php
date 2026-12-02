<?php

declare(strict_types=1);

namespace App\Support\Decimal;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

final readonly class Money extends DecimalValue
{
    protected const int PRECISION = 20;

    protected const int SCALE = 0;

    /** Round a calculated group amount, never an unvalidated money input. */
    public static function fromRoundedDecimal(mixed $amount): self
    {
        if (is_string($amount)) {
            if (! preg_match('/^-?\d+(?:\.\d+)?$/D', $amount)) {
                throw new InvalidArgumentException('Calculated amount must be an ordinary decimal string.');
            }
            $amount = BigDecimal::of($amount);
        }
        if (! $amount instanceof BigDecimal) {
            throw new InvalidArgumentException('Calculated amount must be a decimal string or BigDecimal.');
        }

        return self::fromExactDecimal($amount->toScale(0, RoundingMode::HalfUp));
    }
}
