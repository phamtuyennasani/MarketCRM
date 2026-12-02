<?php

namespace Database\Factories\Catalog;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Customer> */
class CustomerFactory extends Factory
{
    protected $model = Customer::class;

    public function definition(): array
    {
        return ['code' => strtoupper(fake()->unique()->bothify('Cus-########')), 'name' => fake()->words(3, true), 'phone' => null, 'phone_normalized' => null, 'type' => 'WHOLESALE', 'is_active' => true, 'version' => 1];
    }
}
