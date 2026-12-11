<?php

namespace Database\Factories;

use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Create inside a tenant context (organization_id comes from it).
 *
 * @extends Factory<Team>
 */
class TeamFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->randomElement(['North', 'South', 'East', 'West', 'Central', 'Premium', 'Inbound', 'Outbound', 'Renewals', 'Enterprise']).' Team '.fake()->unique()->numberBetween(1, 9999),
            'description' => null,
            'is_active' => true,
        ];
    }
}
