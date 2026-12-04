<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Notifications\NotificationAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Broadcast Channels (Laravel Reverb)
|--------------------------------------------------------------------------
| Private WebSocket channels for CRM Vue SPA real-time notifications.
| Every subscription is strictly scoped to the authenticated active owner.
*/

Broadcast::channel('office.user.{userId}', static function (User $user, string $userId): bool {
    if ($user->id !== $userId || ! User::query()->whereKey($user->id)->where('is_active', true)->exists()) {
        return false;
    }

    try {
        app(NotificationAccess::class)->authorize($user);

        return true;
    } catch (AuthorizationException) {
        return false;
    }
}, ['guards' => ['web']]);
