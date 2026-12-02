<?php

namespace Database\Factories;

use App\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<\App\Models\Product>
 */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'sku' => fake()->unique()->bothify('SKU-#####'),
            'name' => fake()->words(3, true),
            'unit_code' => 'NIU',
            'unit_price' => fake()->randomFloat(6, 1, 10000),
            'currency' => 'PEN',
            'igv_affectation' => '10',
            'is_active' => true,
        ];
    }
}
