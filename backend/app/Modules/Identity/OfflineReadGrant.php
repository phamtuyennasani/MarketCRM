<?php

declare(strict_types=1);

namespace App\Modules\Identity;

use App\Support\Clock\Clock;
use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use LogicException;

final class OfflineReadGrant
{
    public function __construct(private Clock $clock) {}

    /** @return array{server_time:string,offline_read_until:string} */
    public function issue(?DateTimeInterface $deviceExpiry, ?DateTimeInterface $tokenExpiry): array
    {
        $minutes = config('crm.offline_read_ttl_minutes');
        if (! is_int($minutes) || $minutes < 0 || $minutes > 1440) {
            throw new LogicException('CRM_OFFLINE_READ_TTL_MINUTES must be an integer from 0 to 1440.');
        }
        $now = $this->clock->now();
        $until = $now->add(new DateInterval('PT'.$minutes.'M'));
        foreach ([$deviceExpiry, $tokenExpiry] as $expiry) {
            if ($expiry !== null && $expiry < $until) {
                $until = DateTimeImmutable::createFromInterface($expiry);
            }
        }
        $utc = new DateTimeZone('UTC');

        return ['server_time' => $now->setTimezone($utc)->format('Y-m-d\TH:i:s.u\Z'),
            'offline_read_until' => $until->setTimezone($utc)->format('Y-m-d\TH:i:s.u\Z')];
    }
}
