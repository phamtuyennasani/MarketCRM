<?php

namespace App\Support\Errors;

use RuntimeException;

class DomainError extends RuntimeException
{
    /** @param array<string, mixed> $details */
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $httpStatus = 409,
        public readonly array $details = [],
    ) {
        parent::__construct($message);
    }
}
