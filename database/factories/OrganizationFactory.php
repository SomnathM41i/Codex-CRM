<?php

namespace Database\Factories;

use App\Actions\Organizations\ProvisionOrganizationDefaults;
use App\Enums\OrganizationStatus;
use App\Models\BusinessType;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Organizations are created WITH their defaults (system roles, statuses, sources,
 * starter custom fields), exactly like production provisioning.
 *
 * @extends Factory<Organization>
 */
class OrganizationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'business_type_id' => BusinessType::factory(),
            'name' => fake()->company(),
            'code' => Str::upper(Str::random(8)),
            'email' => fake()->companyEmail(),
            'phone' => '+91'.fake()->numerify('98########'),
            'timezone' => 'Asia/Kolkata',
            'default_country' => 'IN',
            'status' => OrganizationStatus::Active,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(
            fn (Organization $organization) => app(ProvisionOrganizationDefaults::class)->handle($organization)
        );
    }

    public function suspended(): static
    {
        return $this->state(fn () => ['status' => OrganizationStatus::Suspended, 'suspended_at' => now()]);
    }
}
