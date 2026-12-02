<?php

namespace App\Support\Commands;

use Illuminate\Support\Str;
use InvalidArgumentException;

final readonly class CommandContext
{
    public function __construct(
        public string $actorUserId,
        public string $operation,
        public string $requestKey,
        public ?string $siteId = null,
    ) {
        if (! Str::isUuid($actorUserId) || ($siteId !== null && ! Str::isUuid($siteId))) {
            throw new InvalidArgumentException('Command actor and site IDs must be UUIDs supplied by server context.');
        }
        if (! preg_match('/\A[a-zA-Z0-9_.:-]{1,100}\z/D', $operation)) {
            throw new InvalidArgumentException('Invalid operation.');
        }
        if (! preg_match('/\A[\x21-\x7e]{1,128}\z/D', $requestKey)) {
            throw new InvalidArgumentException('Request key must contain 1–128 printable ASCII characters without spaces.');
        }
    }
}
