<?php

namespace Database\Factories\Catalog;

use App\Models\Reason;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Reason> */
class ReasonFactory extends Factory
{
    protected $model = Reason::class;

    public function definition(): array
    {
        return ['code' => strtoupper(fake()->unique()->bothify('Rea-########')), 'name' => fake()->words(3, true), 'type' => 'WASTE', 'is_active' => true, 'version' => 1];
    }
}
