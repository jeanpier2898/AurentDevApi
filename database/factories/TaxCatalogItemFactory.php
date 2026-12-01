<?php

namespace Database\Factories;

use App\Models\TaxCatalog;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<\App\Models\TaxCatalogItem>
 */
class TaxCatalogItemFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tax_catalog_id' => TaxCatalog::factory(),
            'code' => fake()->unique()->numerify('##'),
            'description' => fake()->sentence(4),
            'is_active' => true,
        ];
    }
}
