<?php

namespace App\Modules\Notifications\Gateways;

final readonly class PushAddress
{
    public function __construct(public string $fid, public string $project, public string $environment) {}
}
