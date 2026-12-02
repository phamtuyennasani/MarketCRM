<?php

namespace App\Modules\Identity\Events;

use App\Models\AuthDevice;

final readonly class DeviceRevoked
{
    public function __construct(public AuthDevice $device) {}
}
