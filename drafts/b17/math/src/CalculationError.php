<?php

declare(strict_types=1);

namespace DraftB17;

use RuntimeException;

final class CalculationError extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly string $field)
    {
        parent::__construct($reason.':'.$field);
    }
}
