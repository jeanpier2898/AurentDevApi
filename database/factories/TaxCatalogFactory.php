<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<\App\Models\TaxCatalog>
 */
class TaxCatalogFactory extends Factory
{
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->numerify('##'),
            'name' => fake()->words(3, true),
            'source' => 'SUNAT',
            'source_version' => 'UBL 2.1',
            'is_active' => true,
        ];
    }
}
