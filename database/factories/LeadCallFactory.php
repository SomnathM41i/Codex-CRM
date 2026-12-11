<?php

namespace Database\Factories;

use App\Enums\CallOutcome;
use App\Models\Lead;
use App\Models\LeadCall;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<LeadCall> */
class LeadCallFactory extends Factory
{
    public function definition(): array
    {
        return [
            'lead_id' => Lead::factory(),
            'user_id' => User::factory(),
            'called_at' => now(),
            'duration_seconds' => fake()->numberBetween(0, 900),
            'outcome' => fake()->randomElement(CallOutcome::cases()),
            'notes' => fake()->optional()->sentence(),
        ];
    }
}
