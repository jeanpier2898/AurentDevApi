<?php

namespace Database\Factories;

use App\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<\App\Models\Customer>
 */
class CustomerFactory extends Factory
{
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'document_type' => '6',
            'document_number' => fake()->unique()->numerify('20#########'),
            'name' => fake()->company(),
            'email' => fake()->safeEmail(),
            'country_code' => 'PE',
            'is_active' => true,
        ];
    }
}
