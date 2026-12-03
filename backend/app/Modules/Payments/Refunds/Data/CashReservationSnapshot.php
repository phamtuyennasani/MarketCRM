<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Data;

use App\Support\Commands\CanonicalPayload;

final readonly class CashReservationSnapshot
{
    public string $fingerprint;

    /** @var array<string,mixed> */
    public array $lockIds;

    /** @param array<string,mixed> $body
     * @param  array<string,mixed>  $lockIds
     */
    public function __construct(public array $body, array $lockIds)
    {
        $this->lockIds = RefundLockIds::normalize($lockIds);
        $this->fingerprint = (new CanonicalPayload)->hash($body);
    }
}
