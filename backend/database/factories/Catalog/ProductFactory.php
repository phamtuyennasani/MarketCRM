<?php

namespace Database\Factories\Catalog;

use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Product> */
class ProductFactory extends Factory
{
    protected $model = Product::class;

    public function definition(): array
    {
        return ['code' => strtoupper(fake()->unique()->bothify('Pro-########')), 'name' => fake()->words(3, true), 'category' => 'Rau củ', 'unit' => 'kg', 'is_active' => true, 'version' => 1];
    }
}
