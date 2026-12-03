<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Data;

use App\Support\Commands\CanonicalPayload;

/** Immutable origin and live verified progression are deliberately separate. */
final readonly class RefundObligationSnapshot
{
    public string $fingerprint;

    /** @var array<string,mixed> */
    public array $lockIds;

    /** @param array<string,mixed> $creation
     * @param  array<string,mixed>  $current
     * @param  list<array<string,mixed>>  $intents
     * @param  list<array<string,mixed>>  $payouts
     * @param  array<string,mixed>  $lockIds
     */
    public function __construct(public array $creation, public array $current, public array $intents, public array $payouts, array $lockIds)
    {
        $this->lockIds = RefundLockIds::normalize($lockIds);
        $this->fingerprint = (new CanonicalPayload)->hash($this->body());
    }

    /** @return array{creation:array<string,mixed>,current:array<string,mixed>,intents:list<array<string,mixed>>,payouts:list<array<string,mixed>>} */
    public function body(): array
    {
        return ['creation' => $this->creation, 'current' => $this->current, 'intents' => $this->intents, 'payouts' => $this->payouts];
    }
}
