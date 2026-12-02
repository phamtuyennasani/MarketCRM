<?php

namespace App\Livewire\Notifications;

use App\Modules\Notifications\NotificationAccess;

trait AuthorizesNotifications
{
    protected function authorizeNotifications(): void
    {
        app(NotificationAccess::class)->authorize(auth()->user());
    }
}
