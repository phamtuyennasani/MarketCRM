<?php

namespace App\Modules\Notifications\Gateways;

interface PushGateway
{
    /**
     * The caller must not hold a database transaction during provider I/O.
     *
     * @param  array{notification: array{title: string, body: string}, data: array<string, string>}  $payload
     */
    public function send(PushAddress $address, array $payload, int $ttlSeconds): string;
}
