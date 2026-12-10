<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

/**
 * Why an assignment ended (lead_assignments.end_reason).
 */
enum AssignmentEndReason: string
{
    use EnumHelpers;

    case Expired = 'expired';
    case Revoked = 'revoked';
    case Reassigned = 'reassigned';
    case Distributed = 'distributed';
    case ReturnedToPool = 'returned_to_pool';
    case LeadConverted = 'lead_converted';
    case LeadLost = 'lead_lost';
    case UserDeactivated = 'user_deactivated';
    case ManagerRemoved = 'manager_removed';
}
