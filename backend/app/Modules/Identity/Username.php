<?php

namespace App\Modules\Identity;

use App\Models\User;

final class Username
{
    public static function normalize(string $value): string
    {
        return strtolower(trim($value));
    }

    public static function availableFromEmail(string $email): string
    {
        $local = strtolower(explode('@', $email, 2)[0]);
        $base = substr(trim(preg_replace('/[^a-z0-9._-]+/', '-', $local) ?? '', '.-_'), 0, 64);
        $base = $base === '' ? 'user' : $base;
        $username = $base;
        $suffix = 2;
        while (User::query()->where('username', $username)->exists()) {
            $ending = '.'.$suffix++;
            $username = substr($base, 0, 64 - strlen($ending)).$ending;
        }

        return $username;
    }
}
