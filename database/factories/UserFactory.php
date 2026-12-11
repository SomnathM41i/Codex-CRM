<?php

namespace Database\Factories;

use App\Enums\PlatformRole;
use App\Enums\UserStatus;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Users belong to an organization by default: the current tenant if one is set,
 * otherwise a new organization. Use platformAdmin() for platform staff.
 *
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => fn () => app(TenantContext::class)->id() ?? Organization::factory(),
            'platform_role' => null,
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => null,
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'status' => UserStatus::Active,
            'remember_token' => Str::random(10),
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ];
    }

    public function forOrganization(Organization $organization): static
    {
        return $this->state(fn () => ['organization_id' => $organization->getKey(), 'platform_role' => null]);
    }

    /** Codex platform staff: no organization. */
    public function platformAdmin(): static
    {
        return $this->state(fn () => ['organization_id' => null, 'platform_role' => PlatformRole::SuperAdmin]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['status' => UserStatus::Inactive, 'deactivated_at' => now()]);
    }

    /**
     * Give the user one of their organization's system roles
     * (Role::CLIENT_ADMIN, Role::SALES_MANAGER, Role::TELECALLER).
     */
    public function withSystemRole(string $systemKey): static
    {
        return $this->afterCreating(function (User $user) use ($systemKey) {
            app(TenantContext::class)->runAs((int) $user->organization_id, function () use ($user, $systemKey) {
                $user->assignRole(Role::systemRole((int) $user->organization_id, $systemKey));
            });
        });
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * Indicate that the model has two-factor authentication configured.
     */
    public function withTwoFactor(): static
    {
        return $this->state(fn (array $attributes) => [
            'two_factor_secret' => encrypt('secret'),
            'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code-1'])),
            'two_factor_confirmed_at' => now(),
        ]);
    }
}
