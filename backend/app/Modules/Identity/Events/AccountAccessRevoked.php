<?php

namespace App\Modules\Identity\Events;

use App\Models\User;

final readonly class AccountAccessRevoked
{
    public function __construct(public User $user) {}
}
