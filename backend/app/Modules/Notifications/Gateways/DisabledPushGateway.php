<?php

namespace App\Modules\Notifications\Gateways;

final class DisabledPushGateway implements PushGateway
{
    /** @param array{notification: array{title: string, body: string}, data: array<string, string>} $payload */
    public function send(PushAddress $address, array $payload, int $ttlSeconds): string
    {
        throw new PushFailure('CONFIGURATION_ERROR');
    }
}
