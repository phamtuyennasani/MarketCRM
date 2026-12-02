<?php

declare(strict_types=1);

namespace App\Support\Clock;

use DateTimeImmutable;
use DateTimeZone;

final readonly class BusinessCalendar
{
    private DateTimeZone $timezone;

    public function __construct(private Clock $clock, string $timezone = 'Asia/Ho_Chi_Minh')
    {
        $this->timezone = new DateTimeZone($timezone);
    }

    public function today(): string
    {
        return $this->localDate($this->clock->now());
    }

    public function localDate(DateTimeImmutable $instant): string
    {
        return $instant->setTimezone($this->timezone)->format('Y-m-d');
    }
}
