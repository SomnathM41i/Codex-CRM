<?php

namespace App\Support\Followups;

use App\Enums\FollowupStatus;
use App\Models\Lead;
use App\Models\LeadFollowup;

/**
 * leads.next_followup_at is a denormalized copy of the earliest pending follow-up (for lists and
 * sorting). Refresh it inside the transaction that changed the lead's follow-ups.
 */
final class NextFollowup
{
    public function refresh(Lead $lead): void
    {
        $next = LeadFollowup::query()->where('lead_id', $lead->id)->where('status', FollowupStatus::Pending->value)->min('scheduled_at');

        $lead->forceFill(['next_followup_at' => $next])->save();
    }
}
