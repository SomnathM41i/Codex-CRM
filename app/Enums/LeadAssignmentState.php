<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

/**
 * Where a lead is in the assignment lifecycle (leads.assignment_state).
 */
enum LeadAssignmentState: string
{
    use EnumHelpers;

    case Available = 'available';
    case Allocated = 'allocated';
    case Assigned = 'assigned';
    case PendingReview = 'pending_review';
    case OnHold = 'on_hold';
    case Closed = 'closed';
}
