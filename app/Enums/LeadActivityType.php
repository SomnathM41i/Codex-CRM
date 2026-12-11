<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

/**
 * Event types written to the lead timeline (lead_activities.type).
 */
enum LeadActivityType: string
{
    use EnumHelpers;

    // Lifecycle
    case Created = 'created';
    case Imported = 'imported';
    case Updated = 'updated';
    case StatusChanged = 'status_changed';
    case TemperatureChanged = 'temperature_changed';
    case CategoryChanged = 'category_changed';
    case CustomFieldChanged = 'custom_field_changed';
    case Closed = 'closed';
    case Reopened = 'reopened';
    case Deleted = 'deleted';
    case Restored = 'restored';

    // Assignment
    case Allocated = 'allocated';
    case Distributed = 'distributed';
    case Assigned = 'assigned';
    case AssignmentExtended = 'assignment_extended';
    case AssignmentRevoked = 'assignment_revoked';
    case AssignmentExpired = 'assignment_expired';
    case Reassigned = 'reassigned';
    case PutOnHold = 'put_on_hold';
    case HoldReleased = 'hold_released';
    case ReturnedToPool = 'returned_to_pool';

    // Communication
    case CallLogged = 'call_logged';
    case NoteAdded = 'note_added';
    case NoteCorrected = 'note_corrected';
    case FollowupScheduled = 'followup_scheduled';
    case FollowupCompleted = 'followup_completed';
    case FollowupCancelled = 'followup_cancelled';
    case FollowupTransferred = 'followup_transferred';
    case CorrectionRequested = 'correction_requested';
    case CorrectionReviewed = 'correction_reviewed';
}
