<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Data;

/** Complete database-owned progression for exactly one obligation, plus its command aliases. */
final readonly class RefundProgressionGraph
{
    /** @param array<string,mixed> $obligation
     * @param  list<array<string,mixed>>  $intents
     * @param  list<array<string,mixed>>  $payouts
     * @param  list<array<string,mixed>>  $cashEvents
     * @param  list<array<string,mixed>>  $requests
     * @param  array<string,mixed>  $lockIds
     */
    public function __construct(public array $obligation, public array $intents, public array $payouts,
        public array $cashEvents, public array $requests, public array $lockIds) {}
}
