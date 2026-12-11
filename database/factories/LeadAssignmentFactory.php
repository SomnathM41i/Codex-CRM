<?php

namespace Database\Factories;

use App\Enums\AssignmentKind;
use App\Enums\AssignmentStatus;
use App\Models\Lead;
use App\Models\LeadAssignment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Raw assignment rows for tests. It does NOT update the lead's pointer/state:
 * real code must go through the assignment Actions (Phase 6).
 *
 * @extends Factory<LeadAssignment>
 */
class LeadAssignmentFactory extends Factory
{
    public function definition(): array
    {
        $assignedAt = now();

        return [
            'lead_id' => Lead::factory(),
            'kind' => AssignmentKind::Telecaller,
            'assignee_id' => User::factory(),
            'assigned_by' => User::factory(),
            'team_id' => null,
            'duration_days' => 3,
            'assigned_at' => $assignedAt,
            'expires_at' => $assignedAt->addDays(3),
            'original_expires_at' => $assignedAt->addDays(3),
            'status' => AssignmentStatus::Active,
        ];
    }

    public function status(AssignmentStatus $status): static
    {
        return $this->state(fn () => ['status' => $status]);
    }

    public function managerAllocation(): static
    {
        return $this->state(fn () => [
            'kind' => AssignmentKind::ManagerAllocation,
            'duration_days' => null,
            'expires_at' => null,
            'original_expires_at' => null,
        ]);
    }
}
