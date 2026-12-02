<?php

namespace Database\Factories\Catalog;

use App\Models\Supplier;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Supplier> */
class SupplierFactory extends Factory
{
    protected $model = Supplier::class;

    public function definition(): array
    {
        return ['code' => strtoupper(fake()->unique()->bothify('Sup-########')), 'name' => fake()->words(3, true), 'phone' => '0901234567', 'address' => 'Chợ đầu mối', 'contact' => 'Người liên hệ', 'is_active' => true, 'version' => 1];
    }
}
