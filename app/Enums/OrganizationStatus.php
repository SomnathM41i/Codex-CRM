<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

/**
 * Tenant status. 'terminated' exists only for the retention policy (decision P/R).
 */
enum OrganizationStatus: string
{
    use EnumHelpers;

    case Active = 'active';
    case Suspended = 'suspended';
    case Terminated = 'terminated';
}
