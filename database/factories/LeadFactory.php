<?php

namespace Database\Factories;

use App\Enums\LeadAssignmentState;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\LeadStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Create inside a tenant context: status and source resolve to the organization's own
 * default "New" status and "Manual Entry" source.
 *
 * @extends Factory<Lead>
 */
class LeadFactory extends Factory
{
    public function definition(): array
    {
        $national = fake()->randomElement(['9', '8', '7', '6']).fake()->unique()->numerify('#########');

        return [
            'lead_status_id' => fn () => LeadStatus::query()->where('is_default', true)->value('id'),
            'lead_source_id' => fn () => LeadSource::query()->where('slug', LeadSource::MANUAL_ENTRY)->value('id'),
            'lead_category_id' => null,
            'temperature' => null,
            'name' => fake()->name(),
            'mobile_e164' => '+91'.$national,
            'mobile_country' => 'IN',
            'mobile_raw' => $national,
            'email' => fake()->optional(0.7)->safeEmail(),
            'location' => fake()->optional(0.8)->city(),
            'assignment_state' => LeadAssignmentState::Available,
        ];
    }
}
