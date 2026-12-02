<?php

declare(strict_types=1);

namespace Tests\Unit\Shared;

use App\Support\Clock\BusinessCalendar;
use App\Support\Clock\SystemClock;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

class ClockTest extends TestCase
{
    public function test_system_clock_returns_current_immutable_utc_time_even_with_other_default_timezone(): void
    {
        $defaultTimezone = date_default_timezone_get();
        date_default_timezone_set('America/New_York');
        try {
            $before = new DateTimeImmutable('now', new DateTimeZone('UTC'));
            $now = (new SystemClock)->now();
            $after = new DateTimeImmutable('now', new DateTimeZone('UTC'));

            $this->assertSame('UTC', $now->getTimezone()->getName());
            $this->assertGreaterThanOrEqual($before, $now);
            $this->assertLessThanOrEqual($after, $now);
        } finally {
            date_default_timezone_set($defaultTimezone);
        }
    }

    public function test_frozen_clock_preserves_microseconds_and_returns_same_instant_in_utc(): void
    {
        $source = new DateTimeImmutable('2026-12-03 01:00:00.123456+07:00');
        $clock = new FrozenClock($source);

        $this->assertSame('2026-12-02 18:00:00.123456', $clock->now()->format('Y-m-d H:i:s.u'));
        $this->assertSame('UTC', $clock->now()->getTimezone()->getName());
        $this->assertSame($clock->now(), $clock->now());
        $this->assertSame('2026-12-03 01:00:00.123456+07:00', $source->format('Y-m-d H:i:s.uP'));
    }

    public function test_business_day_changes_at_vietnam_midnight_independently_of_utc_day(): void
    {
        $beforeMidnight = new DateTimeImmutable('2026-12-02 16:59:59.999999Z');
        $afterMidnight = new DateTimeImmutable('2026-12-02 17:00:00.000000Z');
        $calendar = new BusinessCalendar(new FrozenClock($afterMidnight));

        $this->assertSame('2026-12-02', $calendar->localDate($beforeMidnight));
        $this->assertSame('2026-12-03', $calendar->localDate($afterMidnight));
        $this->assertSame('2026-12-03', $calendar->today());
        $this->assertSame('2026-12-02 17:00:00.000000', $afterMidnight->format('Y-m-d H:i:s.u'));
    }

    public function test_business_timezone_can_be_injected_without_changing_clock_instant(): void
    {
        $clock = new FrozenClock(new DateTimeImmutable('2026-12-02 18:00:00.654321Z'));
        $this->assertSame('2026-12-03', (new BusinessCalendar($clock))->today());
        $this->assertSame('2026-12-02', (new BusinessCalendar($clock, 'UTC'))->today());
        $this->assertSame('654321', $clock->now()->format('u'));
    }
}
