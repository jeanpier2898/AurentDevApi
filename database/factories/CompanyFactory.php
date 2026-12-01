<?php

namespace Database\Factories;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<\App\Models\Company>
 */
class CompanyFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'ruc' => fake()->unique()->numerify('20#########'),
            'legal_name' => fake()->company().' SAC',
            'status' => 'active',
        ];
    }
}
