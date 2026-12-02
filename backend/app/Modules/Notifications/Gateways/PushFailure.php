<?php

namespace App\Modules\Notifications\Gateways;

use RuntimeException;

final class PushFailure extends RuntimeException
{
    public function __construct(public readonly string $errorCode, public readonly int $httpStatus = 0, public readonly ?int $retryAfter = null, public readonly bool $invalidAddress = false)
    {
        parent::__construct($errorCode);
    }
}
