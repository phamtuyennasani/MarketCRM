<?php

namespace App\Modules\Notifications\Gateways;

use Closure;
use Throwable;

/** Explicit test double; never selected by production configuration. */
final class FakePushGateway implements PushGateway
{
    /** @var list<array{address: PushAddress, payload: array{notification: array{title: string, body: string}, data: array<string, string>}, ttl: int}> */
    public array $sent = [];

    /** @var list<string|Throwable> */
    public array $outcomes = [];

    /** @var (Closure(PushAddress, array{notification: array{title: string, body: string}, data: array<string, string>}): void)|null */
    public ?Closure $beforeSend = null;

    /** @param array{notification: array{title: string, body: string}, data: array<string, string>} $payload */
    public function send(PushAddress $address, array $payload, int $ttlSeconds): string
    {
        $this->beforeSend?->__invoke($address, $payload);
        $this->sent[] = ['address' => $address, 'payload' => $payload, 'ttl' => $ttlSeconds];
        $outcome = array_shift($this->outcomes);
        if ($outcome instanceof Throwable) {
            throw $outcome;
        }

        return $outcome ?? 'fake-message-'.count($this->sent);
    }
}
