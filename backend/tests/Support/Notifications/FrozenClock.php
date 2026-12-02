<?php

namespace Tests\Support\Notifications;

use App\Support\Clock\Clock;
use DateTimeImmutable;
use Illuminate\Support\Carbon;

final class FrozenClock implements Clock
{
    public function __construct(private DateTimeImmutable $instant)
    {
        Carbon::setTestNow($instant);
    }

    public function now(): DateTimeImmutable
    {
        return $this->instant;
    }

    public function advance(string $interval): void
    {
        $this->instant = $this->instant->modify($interval);
        Carbon::setTestNow($this->instant);
    }
}
