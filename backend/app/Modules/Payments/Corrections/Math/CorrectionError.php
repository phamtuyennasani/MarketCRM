<?php

declare(strict_types=1);

namespace App\Modules\Payments\Corrections\Math;

use RuntimeException;

final class CorrectionError extends RuntimeException
{
    public function __construct(public readonly string $errorCode, public readonly int $httpStatus = 409,
        public readonly ?string $field = null)
    {
        parent::__construct($errorCode);
    }
}
