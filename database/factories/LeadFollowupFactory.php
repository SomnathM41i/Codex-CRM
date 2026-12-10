<?php

namespace Database\Factories;

use App\Enums\FollowupStatus;
use App\Models\Lead;
use App\Models\LeadFollowup;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<LeadFollowup> */
class LeadFollowupFactory extends Factory
{
    public function definition(): array
    {
        return [
            'lead_id' => Lead::factory(),
            'created_by' => User::factory(),
            'assigned_to' => fn (array $attributes) => $attributes['created_by'],
            'scheduled_at' => now()->addDay(),
            'notes' => fake()->sentence(),
            'status' => FollowupStatus::Pending,
        ];
    }
}
