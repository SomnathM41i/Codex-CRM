<?php

namespace App\Support\Activity;

use App\Enums\LeadActivityType;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\LeadAssignment;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;

/**
 * Writes one event to a lead's timeline. Records the assignment (and its team snapshot)
 * the event happened under, which later drives manager visibility (decision E).
 * Call it inside the same transaction as the change it describes.
 */
final class LeadActivityRecorder
{
    public function __construct(private readonly TenantContext $tenant) {}

    /**
     * @param  array<string, mixed>  $properties  old/new values, reason, …
     */
    public function record(
        Lead $lead,
        LeadActivityType $type,
        ?Model $subject = null,
        array $properties = [],
        ?LeadAssignment $assignment = null,
        ?int $userId = null,
    ): LeadActivity {
        if ($assignment === null && $lead->current_assignment_id !== null) {
            $assignment = LeadAssignment::query()->find($lead->current_assignment_id);
        }

        return LeadActivity::query()->create([
            'lead_id' => $lead->getKey(),
            'user_id' => $userId ?? auth()->id(),
            'assignment_id' => $assignment?->getKey(),
            'team_id' => $assignment?->team_id,
            'type' => $type,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'properties' => $properties === [] ? null : $properties,
            'support_session_id' => $this->tenant->supportSessionId(),
        ]);
    }
}
