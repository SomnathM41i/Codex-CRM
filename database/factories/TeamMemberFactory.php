<?php

namespace Database\Factories;

use App\Enums\TeamMemberRole;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Create inside a tenant context.
 *
 * @extends Factory<TeamMember>
 */
class TeamMemberFactory extends Factory
{
    public function definition(): array
    {
        return [
            'team_id' => Team::factory(),
            'user_id' => User::factory(),
            'member_role' => TeamMemberRole::Telecaller,
            'joined_at' => now(),
            'left_at' => null,
        ];
    }

    public function manager(): static
    {
        return $this->state(fn () => ['member_role' => TeamMemberRole::Manager]);
    }

    public function left(): static
    {
        return $this->state(fn () => ['left_at' => now()]);
    }
}
