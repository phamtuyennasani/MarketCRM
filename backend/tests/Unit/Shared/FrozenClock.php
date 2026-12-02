<?php

declare(strict_types=1);

namespace Tests\Unit\Shared;

use App\Support\Clock\Clock;
use DateTimeImmutable;
use DateTimeZone;

final readonly class FrozenClock implements Clock
{
    private DateTimeImmutable $instant;

    public function __construct(DateTimeImmutable $instant)
    {
        $this->instant = $instant->setTimezone(new DateTimeZone('UTC'));
    }

    public function now(): DateTimeImmutable
    {
        return $this->instant;
    }
}
