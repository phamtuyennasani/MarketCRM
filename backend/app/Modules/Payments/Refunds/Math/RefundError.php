<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Math;

use RuntimeException;

final class RefundError extends RuntimeException
{
    public function __construct(public readonly string $errorCode, public readonly int $httpStatus = 422, public readonly string $field = '')
    {
        parent::__construct($errorCode.($field === '' ? '' : ': '.$field));
    }
}
