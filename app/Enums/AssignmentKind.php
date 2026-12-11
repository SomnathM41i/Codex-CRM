<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

/**
 * Type of lead_assignments row.
 */
enum AssignmentKind: string
{
    use EnumHelpers;

    case ManagerAllocation = 'manager_allocation';
    case Telecaller = 'telecaller';
}
