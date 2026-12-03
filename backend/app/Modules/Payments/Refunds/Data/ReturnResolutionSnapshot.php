<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Data;

use App\Support\Commands\CanonicalPayload;

/** Internal historical decision and separately verified current state. */
final readonly class ReturnResolutionSnapshot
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
