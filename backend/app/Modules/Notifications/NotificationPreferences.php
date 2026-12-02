<?php

namespace App\Modules\Notifications;

use App\Models\NotificationPreference;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class NotificationPreferences
{
    public function __construct(private NotificationAccess $access) {}

    /** @return array<string, bool> */
    public function get(User $user): array
    {
        $this->access->authorize($user);
        $stored = NotificationPreference::query()->where('user_id', $user->id)->pluck('push_enabled', 'category');
        $result = [];
        foreach (config('notifications.categories') as $category) {
            $result[$category] = (bool) ($stored[$category] ?? true);
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $preferences
     * @return array<string, bool>
     */
    public function update(User $user, array $preferences): array
    {
        $this->access->authorize($user);
        Validator::make(['preferences' => $preferences], [
            'preferences' => ['required', 'array:'.implode(',', config('notifications.categories'))],
            'preferences.*' => ['required', 'boolean'],
        ])->validate();
        DB::transaction(function () use ($user, $preferences): void {
            foreach ($preferences as $category => $enabled) {
                NotificationPreference::query()->updateOrCreate(['user_id' => $user->id, 'category' => $category], ['push_enabled' => (bool) $enabled]);
            }
        });

        return $this->get($user);
    }

    public function enabled(User $user, string $category): bool
    {
        return $this->get($user)[$category] ?? false;
    }
}
