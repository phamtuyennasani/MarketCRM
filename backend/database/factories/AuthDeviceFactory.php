<?php

namespace Database\Factories;

use App\Models\AuthDevice;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AuthDevice> */
class AuthDeviceFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['user_id' => User::factory(), 'token_id' => null, 'name' => 'Thiết bị thử', 'platform' => 'android', 'expires_at' => now()->addDays(30)];
    }
}
